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
 * Site scan (same as the WordPress plugin and the TYPO3 extension, WORD-124/WORD-175): fetches the whole shop – every
 * page of one sales channel up to the limit "scanMaxPages" (default 1000) – over HTTP – only URLs on the channel's own domains (no SSRF), redirects only within them – finds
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
    /**
     * Default page limit of the whole-site scan (setting "scanMaxPages", allowed 1–MAX_PAGES_LIMIT).
     */
    public const MAX_PAGES = 1000;
    public const MAX_PAGES_LIMIT = 5000;
    private const KEY = 'scan.';
    /**
     * Rows per database read while collecting the pages.
     */
    private const BATCH = 250;
    private const LIVE_VERSION = '0fa91ce3e96a4bc2be4bd9ce752c3425';
    /**
     * Technical routes (fallback without SEO URL) and route names of the SEO URLs per page kind.
     */
    private const ROUTES = ['landing' => 'landingPage/', 'category' => 'navigation/', 'product' => 'detail/'];
    private const ROUTE_NAMES = ['landing' => 'frontend.landing.page', 'category' => 'frontend.navigation.page', 'product' => 'frontend.detail.page'];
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
     * Page limit of the whole-site scan: setting "scanMaxPages" (default 1000, allowed 1–5000).
     */
    public function maxPages(string $channel = ''): int
    {
        try {
            $v = $this->config->get(Settings::PREFIX . 'scanMaxPages', $channel !== '' ? $channel : null);
        } catch (\Throwable) {
            $v = null;
        }

        return \is_numeric($v) && (int) $v > 0 ? \max(1, \min(self::MAX_PAGES_LIMIT, (int) $v)) : self::MAX_PAGES;
    }

    /**
     * Pages of the sales channel – the whole shop, most important first: the start page of every domain, then CMS
     * pages (landing pages, categories of the footer and service navigation), all active visible categories of the
     * main navigation, then all active products visible in the channel (main products, newest first). Per language
     * one domain; canonical SEO URL of that language, otherwise the technical route (/navigation/…, /detail/…).
     * Read in pages of BATCH rows straight from the tables (no entities loaded), deduplicated (trailing slash), own
     * domains only, at most maxPages().
     *
     * @return list<string>
     */
    public function collectUrls(string $channel): array
    {
        $max = $this->maxPages($channel);
        $own = $this->ownOrigins($channel);
        $seen = [];
        $out = [];
        $add = static function (string $url) use (&$seen, &$out, $own, $max): bool {
            if (\count($out) >= $max) {
                return false;
            }
            $url = (string) \strtok($url, '#');
            $key = \rtrim($url, '/'); // "https://shop.de/de" and "https://shop.de/de/" are one page
            if ($url !== '' && !isset($seen[$key]) && \in_array(self::origin($url), $own, true)) {
                $seen[$key] = true;
                $out[] = $url;
            }

            return \count($out) < $max;
        };

        $domains = $this->db->fetchAllAssociative(
            'SELECT url, LOWER(HEX(language_id)) AS lang FROM sales_channel_domain WHERE sales_channel_id = UNHEX(:c) ORDER BY created_at',
            ['c' => $channel]
        );
        $langs = [];
        foreach ($domains as $d) {
            if (\preg_match('#^https?://#i', (string) $d['url']) !== 1) {
                continue;
            }
            $base = \rtrim((string) $d['url'], '/') . '/';
            $add($base);
            $langs[(string) $d['lang']] ??= $base;
        }
        $nav = $this->db->fetchAssociative(
            'SELECT LOWER(HEX(navigation_category_id)) AS nav, LOWER(HEX(footer_category_id)) AS footer, LOWER(HEX(service_category_id)) AS service
             FROM sales_channel WHERE id = UNHEX(:c)',
            ['c' => $channel]
        ) ?: [];
        $menus = \array_values(\array_filter([(string) ($nav['footer'] ?? ''), (string) ($nav['service'] ?? '')], static fn (string $id): bool => \preg_match('/^[a-f0-9]{32}$/', $id) === 1));
        $main = \preg_match('/^[a-f0-9]{32}$/', (string) ($nav['nav'] ?? '')) === 1 ? [(string) $nav['nav']] : [];

        $phases = [
            ['landing', []],
            ['category', $menus],
            ['category', $main],
            ['product', []],
        ];
        foreach ($phases as [$kind, $roots]) {
            if ($kind === 'category' && $roots === []) {
                continue;
            }
            foreach ($langs as $lang => $base) {
                for ($offset = 0; \count($out) < $max; $offset += self::BATCH) {
                    $rows = $this->pageRows($kind, $channel, $lang, $roots, $offset);
                    foreach ($rows as $r) {
                        $path = (string) ($r['seo'] ?? '') !== '' ? (string) $r['seo'] : self::ROUTES[$kind] . (string) $r['id'];
                        if (!$add($base . \ltrim($path, '/'))) {
                            break 4;
                        }
                    }
                    if (\count($rows) < self::BATCH) {
                        break;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    public function start(string $channel): array
    {
        $bases = $this->bases($channel);
        $state = [
            'status' => 'running',
            'channel' => $channel,
            'started' => \time(),
            'finished' => 0,
            // compact entries "<index of the domain base>|<rest of the URL>": small state for thousands of pages
            'bases' => $bases,
            'urls' => self::pack($this->collectUrls($channel), $bases),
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
            $url = self::unpack((string) $urls[(int) $state['pos']], (array) ($state['bases'] ?? []));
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
     * Catalog services found so far (without the shop and the consent tool itself).
     *
     * @param array<string, mixed> $state
     */
    public static function foundCount(array $state): int
    {
        return \count(\array_diff(\array_keys((array) ($state['found'] ?? [])), ['shopware', 'mignuti_consent']));
    }

    /**
     * One batch of pages: entity ID (hex) and its canonical SEO path in the language (or null).
     *
     * @param list<string> $roots category IDs whose trees are read (kind "category")
     *
     * @return list<array<string, mixed>>
     */
    private function pageRows(string $kind, string $channel, string $lang, array $roots, int $offset): array
    {
        $seo = 'LEFT JOIN seo_url s ON s.foreign_key = x.id AND s.route_name = :route AND s.sales_channel_id = UNHEX(:c)
                AND s.language_id = UNHEX(:l) AND s.is_canonical = 1 AND s.is_deleted = 0';
        $params = ['c' => $channel, 'l' => $lang, 'v' => self::LIVE_VERSION, 'route' => self::ROUTE_NAMES[$kind]];
        $limit = ' LIMIT ' . self::BATCH . ' OFFSET ' . $offset;
        try {
            if ($kind === 'landing') {
                return $this->db->fetchAllAssociative(
                    'SELECT LOWER(HEX(x.id)) AS id, MIN(s.seo_path_info) AS seo FROM landing_page x
                     JOIN landing_page_sales_channel lc ON lc.landing_page_id = x.id AND lc.landing_page_version_id = x.version_id AND lc.sales_channel_id = UNHEX(:c)
                     ' . $seo . '
                     WHERE x.version_id = UNHEX(:v) AND x.active = 1
                     GROUP BY x.id ORDER BY MIN(x.created_at), x.id' . $limit,
                    $params
                );
            }
            if ($kind === 'category') {
                $tree = [];
                foreach ($roots as $i => $root) {
                    // below the root only (the root of the main navigation is the start page)
                    $tree[] = 'x.path LIKE :p' . $i;
                    $params['p' . $i] = '%|' . $root . '|%';
                }

                return $this->db->fetchAllAssociative(
                    'SELECT LOWER(HEX(x.id)) AS id, MIN(s.seo_path_info) AS seo FROM category x
                     ' . $seo . '
                     WHERE x.version_id = UNHEX(:v) AND x.active = 1 AND x.visible = 1 AND x.type = \'page\' AND (' . \implode(' OR ', $tree) . ')
                     GROUP BY x.id ORDER BY MIN(x.level), MIN(x.auto_increment)' . $limit,
                    $params
                );
            }

            // main products (variants share the layout); visibility is set on the main product
            return $this->db->fetchAllAssociative(
                'SELECT LOWER(HEX(x.id)) AS id, MIN(s.seo_path_info) AS seo FROM product x
                 JOIN product_visibility pv ON pv.product_id = x.id AND pv.product_version_id = x.version_id AND pv.sales_channel_id = UNHEX(:c)
                 ' . $seo . '
                 WHERE x.version_id = UNHEX(:v) AND x.parent_id IS NULL AND x.active = 1
                 GROUP BY x.id ORDER BY MAX(COALESCE(x.updated_at, x.created_at)) DESC, MIN(x.auto_increment)' . $limit,
                $params
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Base URL (with trailing slash) of every domain of the channel, longest first.
     *
     * @return list<string>
     */
    private function bases(string $channel): array
    {
        $out = [];
        foreach ($this->db->fetchFirstColumn('SELECT url FROM sales_channel_domain WHERE sales_channel_id = UNHEX(:c)', ['c' => $channel]) as $u) {
            if (\preg_match('#^https?://#i', (string) $u) === 1) {
                $out[] = \rtrim((string) $u, '/') . '/';
            }
        }
        $out = \array_values(\array_unique($out));
        \usort($out, static fn (string $a, string $b): int => \strlen($b) <=> \strlen($a));

        return $out;
    }

    /**
     * @param list<string> $urls
     * @param list<string> $bases
     *
     * @return list<string>
     */
    private static function pack(array $urls, array $bases): array
    {
        $out = [];
        foreach ($urls as $url) {
            $entry = '-|' . $url;
            foreach ($bases as $i => $base) {
                if (\str_starts_with($url, $base)) {
                    $entry = $i . '|' . \substr($url, \strlen($base));

                    break;
                }
            }
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * @param array<int|string, mixed> $bases
     */
    private static function unpack(string $entry, array $bases): string
    {
        $parts = \explode('|', $entry, 2);
        if (\count($parts) !== 2) {
            return $entry; // full URL (state of version 1.1)
        }
        if ($parts[0] === '-') {
            return $parts[1];
        }

        return \ctype_digit($parts[0]) && isset($bases[(int) $parts[0]]) ? (string) $bases[(int) $parts[0]] . $parts[1] : $entry;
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
