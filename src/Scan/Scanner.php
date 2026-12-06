<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Scan;

use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use Mignuti\Consent\Support\ServiceCatalog;
use Mignuti\Consent\Support\Settings;
use Mignuti\Consent\Support\StateStore;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Site scan (same as the WordPress plugin and the TYPO3 extension, WORD-124): fetches up to MAX_PAGES pages of one
 * sales channel over HTTP – only URLs on the channel's own domains (no SSRF), redirects only within them – finds
 * catalog services and other third-party hosts (Detector) and suggests the services for the setting "services".
 * Pages are fetched with a signed header (HMAC with the kernel secret, valid 10–20 minutes) and a random query
 * parameter (own HTTP cache key, so Shopware's cache never answers); with the header the storefront leaves the HTML
 * untouched (no banner, no embed filter) and marks the response no-store. State per sales channel in StateStore.
 * Used by the admin module (in steps) and by the console command mignuti-consent:scan.
 *
 * Docker/proxy setups where the shop cannot reach its own public URL: set MIGNUTI_CONSENT_SCAN_CONNECT_TO (environment
 * or .env) to "host:port" (e.g. "127.0.0.1:80") – the scan connects there and keeps the domain in the Host header.
 */
final class Scanner
{
    public const HEADER = 'X-Mignuti-Consent-Scan';
    /**
     * Query parameter with a random value on every scan fetch (bypasses the HTTP cache).
     */
    public const QUERY = 'mignuti-consent-scan';
    /**
     * Gate key for the Pro part (scheduled scan with report); not wired before the launch.
     */
    public const PRO_GATE = 'consent_scan';
    private const KEY = 'scan.';
    private const MAX_PAGES = 40;
    private const MAX_HOSTS = 60;
    private const MAX_PAGES_PER_HIT = 5;
    private const MAX_BYTES = 1500000;

    private ?Client $client = null;

    public function __construct(
        private readonly Connection $db,
        private readonly StateStore $store,
        private readonly SystemConfigService $config,
        private readonly string $secret,
    ) {
    }

    public function token(int $offset = 0): string
    {
        return \hash_hmac('sha256', 'mignuti_consent_scan|' . (\intdiv(\time(), 600) + $offset), $this->secret . '|mignuti_consent');
    }

    /**
     * Page fetch of the site scan (valid signed header)? Then the storefront leaves the HTML untouched.
     */
    public function isScanRequest(Request $request): bool
    {
        $sent = (string) $request->headers->get(self::HEADER, '');
        if ($sent === '' || $this->secret === '') {
            return false;
        }

        return \hash_equals($this->token(), $sent) || \hash_equals($this->token(-1), $sent);
    }

    /**
     * Storefront sales channels with their domains (for the admin module and the command).
     *
     * @return list<array{id: string, name: string, domains: list<string>}>
     */
    public function channels(): array
    {
        $rows = $this->db->fetchAllAssociative(
            'SELECT LOWER(HEX(sc.id)) AS id, COALESCE(MAX(sct.name), \'\') AS name, GROUP_CONCAT(DISTINCT d.url ORDER BY d.url SEPARATOR \'|\') AS urls
             FROM sales_channel sc
             JOIN sales_channel_domain d ON d.sales_channel_id = sc.id
             LEFT JOIN sales_channel_translation sct ON sct.sales_channel_id = sc.id
             WHERE sc.type_id = UNHEX(\'8A243080F92E4C719546314B577CF82B\')
             GROUP BY sc.id ORDER BY name'
        );
        $out = [];
        foreach ($rows as $r) {
            $urls = \array_values(\array_filter(\explode('|', (string) $r['urls']), static fn (string $u): bool => \preg_match('#^https?://#i', $u) === 1));
            if ($urls !== []) {
                $out[] = ['id' => (string) $r['id'], 'name' => (string) $r['name'], 'domains' => $urls];
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function state(string $channel): array
    {
        $s = $this->store->get(self::KEY . $channel);

        return \is_array($s) ? $s : ['status' => 'none'];
    }

    /**
     * Pages of the sales channel: the root of every domain, then category pages, landing pages and a few products
     * (canonical SEO URLs of the domain's language).
     *
     * @return list<string>
     */
    public function collectUrls(string $channel): array
    {
        $domains = $this->db->fetchAllAssociative(
            'SELECT url, LOWER(HEX(language_id)) AS lang FROM sales_channel_domain WHERE sales_channel_id = UNHEX(:c) ORDER BY created_at',
            ['c' => $channel]
        );
        $urls = [];
        foreach ($domains as $d) {
            if (\preg_match('#^https?://#i', (string) $d['url']) === 1) {
                $urls[] = \rtrim((string) $d['url'], '/') . '/';
            }
        }
        $first = $domains[0] ?? null;
        if ($first !== null) {
            $base = \rtrim((string) $first['url'], '/') . '/';
            foreach (['frontend.navigation.page' => 25, 'frontend.landing.page' => 5, 'frontend.detail.page' => 10] as $route => $limit) {
                $paths = $this->db->fetchFirstColumn(
                    'SELECT seo_path_info FROM seo_url WHERE sales_channel_id = UNHEX(:c) AND language_id = UNHEX(:l)
                     AND route_name = :r AND is_canonical = 1 AND is_deleted = 0 ORDER BY updated_at DESC, created_at DESC LIMIT ' . $limit,
                    ['c' => $channel, 'l' => (string) $first['lang'], 'r' => $route]
                );
                foreach ($paths as $p) {
                    $urls[] = $base . \ltrim((string) $p, '/');
                }
            }
        }

        return \array_slice(\array_values(\array_unique($urls)), 0, self::MAX_PAGES);
    }

    /**
     * @return array<string, mixed>
     */
    public function start(string $channel): array
    {
        $state = [
            'status' => 'running',
            'channel' => $channel,
            'started' => \time(),
            'finished' => 0,
            'urls' => $this->collectUrls($channel),
            'pos' => 0,
            'scanned' => 0,
            'failed' => 0,
            'failedUrls' => [],
            'found' => [],
            'hosts' => [],
        ];
        if ($state['urls'] === []) {
            $state['status'] = 'done';
            $state['finished'] = \time();
            $state['error'] = 'domain';
        }
        $this->save($channel, $state);

        return $state;
    }

    /**
     * Next pages until the time budget is used up.
     *
     * @return array<string, mixed>
     */
    public function step(string $channel, float $budget = 8.0): array
    {
        $state = $this->state($channel);
        if (($state['status'] ?? '') !== 'running') {
            return $state;
        }
        $own = $this->ownOrigins($channel);
        $detector = new Detector(Detector::rules(ServiceCatalog::catalog()), (string) \parse_url($own[0] ?? '', \PHP_URL_HOST));
        $t0 = \microtime(true);
        $urls = (array) $state['urls'];
        while ((int) $state['pos'] < \count($urls) && \microtime(true) - $t0 < $budget) {
            $url = (string) $urls[(int) $state['pos']];
            $state['pos'] = (int) $state['pos'] + 1;
            $html = $this->fetch($own, $url);
            if ($html === null) {
                ++$state['failed'];
                if (\count($state['failedUrls']) < 10) {
                    $state['failedUrls'][] = $url;
                }

                continue;
            }
            ++$state['scanned'];
            $hit = $detector->detect($html);
            foreach ($hit['services'] as $key => $evidence) {
                $row = $state['found'][$key] ?? ['count' => 0, 'pages' => [], 'evidence' => $evidence];
                ++$row['count'];
                if (\count($row['pages']) < self::MAX_PAGES_PER_HIT) {
                    $row['pages'][] = $url;
                }
                $state['found'][$key] = $row;
            }
            foreach ($hit['hosts'] as $host => $label) {
                if (!isset($state['hosts'][$host]) && \count($state['hosts']) >= self::MAX_HOSTS) {
                    continue;
                }
                $row = $state['hosts'][$host] ?? ['count' => 0, 'pages' => [], 'label' => $label];
                ++$row['count'];
                if (\count($row['pages']) < self::MAX_PAGES_PER_HIT) {
                    $row['pages'][] = $url;
                }
                $state['hosts'][$host] = $row;
            }
        }
        if ((int) $state['pos'] >= \count($urls)) {
            $state['status'] = 'done';
            $state['finished'] = \time();
        }
        $this->save($channel, $state);

        return $state;
    }

    /**
     * Whole scan (console command).
     *
     * @return array<string, mixed>
     */
    public function run(string $channel): array
    {
        $state = $this->start($channel);
        while (($state['status'] ?? '') === 'running') {
            $state = $this->step($channel, 30.0);
        }

        return $state;
    }

    /**
     * Found catalog services with the category in effect and whether they are configured for the channel.
     *
     * @return list<array<string, mixed>>
     */
    public function suggestions(string $channel): array
    {
        $state = $this->state($channel);
        $catalog = ServiceCatalog::catalog();
        $parsed = ServiceCatalog::parse($this->configured($channel));
        $out = [];
        foreach ((array) ($state['found'] ?? []) as $key => $row) {
            if (!isset($catalog[$key]) || $key === 'mignuti_consent' || $key === 'shopware') {
                continue;
            }
            $out[] = [
                'key' => (string) $key,
                'name' => (string) $catalog[$key]['name'],
                'category' => $parsed['cats'][$key] ?? (string) ($catalog[$key]['category'] ?? 'marketing'),
                'active' => \in_array($key, $parsed['keys'], true),
                'count' => (int) $row['count'],
                'firstPage' => (string) ($row['pages'][0] ?? ''),
                'evidence' => (string) $row['evidence'],
            ];
        }
        \usort($out, static fn (array $a, array $b): int => [$a['active'], -$a['count']] <=> [$b['active'], -$b['count']]);

        return $out;
    }

    /**
     * Current value of the setting "services" in effect for the channel (inherits the global value).
     */
    public function configured(string $channel): string
    {
        try {
            $v = $this->config->get(Settings::PREFIX . 'services', $channel !== '' ? $channel : null);
        } catch (\Throwable) {
            return '';
        }

        return \is_scalar($v) ? (string) $v : '';
    }

    /**
     * Adds the services (with category) to the setting "services" of the sales channel (keeps existing entries).
     *
     * @param list<string> $keys
     * @param array<string, string> $cats
     *
     * @return int number of entries added or changed
     */
    public function apply(string $channel, array $keys, array $cats): int
    {
        $catalog = ServiceCatalog::catalog();
        $parsed = ServiceCatalog::parse($this->configured($channel));
        $changed = 0;
        foreach ($keys as $k) {
            $k = \strtolower((string) $k);
            if (!isset($catalog[$k]) || $k === 'mignuti_consent') {
                continue;
            }
            if (!\in_array($k, $parsed['keys'], true)) {
                $parsed['keys'][] = $k;
                ++$changed;
            }
            $cat = (string) ($cats[$k] ?? '');
            if (\in_array($cat, ServiceCatalog::CATEGORIES, true) && ($parsed['cats'][$k] ?? (string) ($catalog[$k]['category'] ?? '')) !== $cat) {
                $parsed['cats'][$k] = $cat;
                ++$changed;
            }
        }
        if ($changed > 0) {
            $this->config->set(Settings::PREFIX . 'services', ServiceCatalog::format($parsed['keys'], $parsed['cats']), $channel !== '' ? $channel : null);
        }

        return $changed;
    }

    /**
     * Rows for a report (Pro: scheduled scan with PDF – prepared, gate "consent_scan" not wired yet).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: int, 4: string}>
     */
    public function reportRows(string $channel): array
    {
        $rows = [];
        foreach ($this->suggestions($channel) as $s) {
            $rows[] = ['service', $s['name'], $s['category'], $s['count'], $s['firstPage']];
        }
        foreach ((array) ($this->state($channel)['hosts'] ?? []) as $host => $h) {
            $rows[] = ['host', (string) $host, (string) $h['label'], (int) $h['count'], (string) ($h['pages'][0] ?? '')];
        }

        return $rows;
    }

    /**
     * @param array<string, mixed> $state
     */
    private function save(string $channel, array $state): void
    {
        $this->store->set(self::KEY . $channel, $state, 30 * 86400);
    }

    /**
     * scheme://host[:port] of every domain of the channel.
     *
     * @return list<string>
     */
    private function ownOrigins(string $channel): array
    {
        $out = [];
        foreach ($this->db->fetchFirstColumn('SELECT url FROM sales_channel_domain WHERE sales_channel_id = UNHEX(:c) ORDER BY created_at', ['c' => $channel]) as $u) {
            $o = self::origin((string) $u);
            if ($o !== '') {
                $out[] = $o;
            }
        }

        return \array_values(\array_unique($out));
    }

    private static function origin(string $url): string
    {
        $p = \parse_url($url);
        if (!\is_array($p) || !isset($p['scheme'], $p['host']) || !\in_array(\strtolower($p['scheme']), ['http', 'https'], true)) {
            return '';
        }
        $scheme = \strtolower($p['scheme']);
        $port = isset($p['port']) ? (int) $p['port'] : ($scheme === 'https' ? 443 : 80);

        return $scheme . '://' . \strtolower($p['host']) . ':' . $port;
    }

    /**
     * scheme://host[:port] without the default port.
     */
    private static function base(string $origin): string
    {
        $i = (int) \strrpos($origin, ':');
        $port = \substr($origin, $i + 1);

        return \in_array($port, ['80', '443'], true) ? \substr($origin, 0, $i) : $origin;
    }

    /**
     * GET of an own page (signed header, no redirects outside the own origins, max. 1.5 MB).
     *
     * @param list<string> $own
     */
    private function fetch(array $own, string $url): ?string
    {
        for ($hop = 0; $hop < 3; ++$hop) {
            $origin = self::origin($url);
            if ($origin === '' || !\in_array($origin, $own, true)) {
                return null;
            }
            $options = [
                'headers' => [self::HEADER => $this->token(), 'User-Agent' => 'MignutiConsent-Scan/1.0', 'Accept' => 'text/html'],
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => 10,
                'connect_timeout' => 4,
                // own cache key: Shopware's HTTP cache (and a reverse proxy) must not answer with the cached page
                'query' => [self::QUERY => \bin2hex(\random_bytes(6))],
            ];
            // .env values reach $_SERVER/$_ENV (Symfony Dotenv), real environment variables getenv()
            $connect = (string) ($_SERVER['MIGNUTI_CONSENT_SCAN_CONNECT_TO'] ?? $_ENV['MIGNUTI_CONSENT_SCAN_CONNECT_TO'] ?? (\getenv('MIGNUTI_CONSENT_SCAN_CONNECT_TO') ?: ''));
            if (\preg_match('/^[A-Za-z0-9.\-]+:\d{1,5}$/', $connect) === 1) {
                [, $rest] = \explode('://', $origin, 2);
                $options['curl'] = [\CURLOPT_CONNECT_TO => [$rest . ':' . $connect]];
            }
            try {
                $resp = $this->client()->request('GET', $url, $options);
            } catch (\Throwable) {
                return null;
            }
            $code = $resp->getStatusCode();
            if ($code >= 300 && $code < 400 && $resp->getHeaderLine('Location') !== '') {
                $loc = $resp->getHeaderLine('Location');
                $url = \str_starts_with($loc, '/') && !\str_starts_with($loc, '//') ? self::base($origin) . $loc : $loc;

                continue;
            }
            if ($code < 200 || $code >= 300) {
                return null;
            }

            return (string) $resp->getBody()->read(self::MAX_BYTES);
        }

        return null;
    }

    private function client(): Client
    {
        return $this->client ??= new Client();
    }
}
