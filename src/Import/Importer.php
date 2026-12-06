<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Import;

use Doctrine\DBAL\Connection;
use GuzzleHttp\Client;
use Mignuti\Consent\Scan\Scanner;
use Mignuti\Consent\Support\ServiceCatalog;
use Mignuti\Consent\Support\Settings;
use Mignuti\Consent\Support\StateStore;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * Import from Cookiebot (same as the TYPO3 extension, WORD-125): the public configuration cc.js of a domain group –
 * the file every visitor's browser loads – fetched on the server. Services are mapped to catalog entries (name,
 * cookie names, provider host); the rest becomes an own service (setting "customServices"). Cookiebot itself is never
 * changed. Shopware's own cookie consent needs no import (the plugin mirrors it anyway). Other Shopware consent
 * extensions keep their data in undocumented tables – they are only detected and named (hint in the admin module),
 * the site scan finds their services instead.
 */
final class Importer
{
    private const KEY = 'import.';

    private const ALIASES = [
        'facebookpixel' => 'metapixel', 'metapixel' => 'metapixel', 'googletagmanager' => 'gtm', 'googleanalytics' => 'ga4',
        'googleanalytics4' => 'ga4', 'googleads' => 'gads', 'googlemaps' => 'gmaps', 'googlefonts' => 'gfonts',
        'googlerecaptcha' => 'recaptcha', 'recaptcha' => 'recaptcha', 'youtube' => 'youtube', 'vimeo' => 'vimeo',
        'linkedin' => 'linkedin', 'linkedininsighttag' => 'linkedin', 'microsoftclarity' => 'clarity', 'clarity' => 'clarity',
        'hotjar' => 'hotjar', 'hubspot' => 'hubspot', 'matomo' => 'matomo', 'etracker' => 'etracker', 'facebook' => 'facebook',
        'instagram' => 'instagram', 'twitter' => 'x_embed', 'xtwitter' => 'x_embed', 'tiktok' => 'tiktok_pixel',
        'pinterest' => 'pinterest_tag', 'cloudflare' => 'cloudflare', 'stripe' => 'stripe', 'paypal' => 'paypal',
        'spotify' => 'spotify', 'soundcloud' => 'soundcloud', 'openstreetmap' => 'openstreetmap', 'mailchimp' => 'mailchimp',
    ];

    /**
     * Cookiebot table → category.
     */
    private const CB_TABLES = ['Necessary' => 'necessary', 'Preference' => 'preferences', 'Statistics' => 'statistics', 'Advertising' => 'marketing', 'Unclassified' => 'marketing'];

    private const SKIP = ['cookiebot', 'usercentrics', 'shopware', 'mignuticonsent'];

    /**
     * Name fragments of other consent extensions (detection only).
     */
    private const OTHER_PLUGINS = ['cookie', 'consent', 'gdpr', 'dsgvo', 'usercentrics', 'cookiebot'];

    private ?Client $client = null;

    public function __construct(
        private readonly Connection $db,
        private readonly StateStore $store,
        private readonly SystemConfigService $config,
    ) {
    }

    /**
     * Fetches the public Cookiebot configuration of a domain group. Cookiebot answers only for a domain of the
     * group, hence the referer (a domain of the shop that is registered there).
     */
    public function fetchCookiebot(string $cbid, string $referer): string
    {
        if (\preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $cbid) !== 1) {
            throw new \InvalidArgumentException('cbid');
        }
        $host = (string) (\parse_url(\str_contains($referer, '://') ? $referer : 'https://' . $referer, \PHP_URL_HOST) ?? '');
        if (\preg_match('/^[a-z0-9.\-]{1,253}$/i', $host) !== 1) {
            throw new \InvalidArgumentException('referer');
        }
        $url = 'https://consent.cookiebot.com/' . \strtolower($cbid) . '/cc.js?renew=false&referer=' . \rawurlencode($host) . '&dnt=false&init=false';
        $res = $this->client()->request('GET', $url, [
            'headers' => ['Referer' => 'https://' . $host . '/', 'User-Agent' => 'Mozilla/5.0 (compatible; MignutiConsent-Import)'],
            'timeout' => 20,
            'connect_timeout' => 5,
            'http_errors' => false,
            'allow_redirects' => false,
        ]);
        if ($res->getStatusCode() !== 200) {
            throw new \RuntimeException('HTTP ' . $res->getStatusCode());
        }

        return \substr((string) $res->getBody(), 0, 3000000);
    }

    /**
     * Parses cc.js: cookie tables per category ([name, domain, purpose, expiry, type, …, source host, …]) and the
     * provider list privacyPolicies ([host, name, url]). Pure function.
     *
     * @return list<array<string, mixed>>
     */
    public static function parseCookiebot(string $js): array
    {
        $providers = [];
        foreach (self::jsArray($js, 'privacyPolicies') as $p) {
            if (\is_array($p) && isset($p[0], $p[1])) {
                $providers[\strtolower(\trim((string) $p[0]))] = ['name' => \trim((string) $p[1]), 'url' => (string) ($p[2] ?? '')];
            }
        }
        $split = static fn ($v): array => \array_values(\array_filter(\array_map('trim', \preg_split('#<br\s*/?>|,#i', \strtolower((string) $v)) ?: [])));
        $byHost = [];
        foreach (self::CB_TABLES as $table => $cat) {
            foreach (self::jsArray($js, 'cookieTable' . $table) as $row) {
                // Cookiebot's own consent cookies are replaced by ours.
                if (!\is_array($row) || ($row[0] ?? '') === '' || \in_array(\strtolower((string) $row[0]), ['cookieconsent', 'cookieconsentbulkticket', 'cookieconsentbulksetting'], true)) {
                    continue;
                }
                $sources = $split($row[7] ?? '');
                $domains = $split($row[1] ?? '');
                $host = $sources[0] ?? ($domains[0] ?? '');
                $type = \strtolower((string) ($row[4] ?? ''));
                $key = $host . '|' . $cat;
                $byHost[$key] ??= ['host' => $host, 'domain' => $domains[0] ?? '', 'hosts' => [], 'category' => $cat, 'cookies' => []];
                $byHost[$key]['hosts'] = \array_values(\array_unique(\array_merge($byHost[$key]['hosts'], $sources, $domains)));
                $byHost[$key]['cookies'][] = [
                    'name' => \str_replace('#', '*', (string) $row[0]), // Cookiebot marks variable parts with #
                    'type' => \str_contains($type, 'local') ? 'localStorage' : (\str_contains($type, 'session') ? 'sessionStorage' : (\str_contains($type, 'indexeddb') ? 'indexedDB' : 'cookie')),
                    'duration' => (string) ($row[3] ?? ''),
                    'purpose' => \trim(\html_entity_decode(\strip_tags((string) ($row[2] ?? '')))),
                ];
            }
        }
        $services = [];
        foreach ($byHost as $g) {
            $prov = self::provider($providers, $g['host']) ?? self::provider($providers, $g['domain']);
            $services[] = [
                'name' => $prov['name'] ?? $g['host'],
                'provider' => $prov['name'] ?? '',
                'privacy' => $prov['url'] ?? '',
                'category' => $g['category'],
                'hosts' => $g['hosts'],
                'cookies' => $g['cookies'],
            ];
        }

        return $services;
    }

    /**
     * Catalog key for an imported service ('' = own service, 'skip' = the consent tool itself).
     *
     * @param array<string, mixed> $svc
     * @param array<string, array<string, mixed>> $catalog
     */
    public static function match(array $svc, array $catalog): string
    {
        $n = self::norm((string) $svc['name']);
        foreach (self::SKIP as $s) {
            if ($n !== '' && \str_contains($n, $s)) {
                return 'skip';
            }
        }
        if (isset(self::ALIASES[$n], $catalog[self::ALIASES[$n]])) {
            return self::ALIASES[$n];
        }
        $hits = [];
        foreach ($catalog as $key => $entry) {
            $cn = self::norm((string) ($entry['name'] ?? ''));
            if ($cn !== '' && ($cn === $n || self::norm((string) $key) === $n)) {
                return (string) $key;
            }
            if ($cn !== '' && \strlen($n) >= 5 && (\str_contains($cn, $n) || \str_contains($n, $cn))) {
                $hits[] = (string) $key;
            }
        }
        if (\count($hits) === 1) {
            return $hits[0];
        }
        // Cookie names: the catalog entry that documents most of them (unique best).
        $names = \array_map(static fn (array $c): string => \strtolower((string) $c['name']), (array) ($svc['cookies'] ?? []));
        if ($names !== []) {
            $score = [];
            foreach ($catalog as $key => $entry) {
                foreach ((array) ($entry['cookies'] ?? []) as $c) {
                    $cn = \strtolower((string) ($c['name'] ?? ''));
                    $prefix = \rtrim($cn, '*');
                    foreach ($names as $n2) {
                        if ($cn !== '' && ($n2 === $cn || ($prefix !== $cn && $prefix !== '' && \str_starts_with($n2, $prefix)))) {
                            $score[$key] = ($score[$key] ?? 0) + 1;
                        }
                    }
                }
            }
            \arsort($score);
            $top = \array_slice($score, 0, 2, true);
            if ($top !== [] && (\count($top) === 1 || \array_values($top)[0] > \array_values($top)[1])) {
                return (string) \array_key_first($top);
            }
        }
        // Hosts: the catalog hosts of exactly one service.
        $byHost = [];
        foreach ((array) ($svc['hosts'] ?? []) as $h) {
            foreach ($catalog as $key => $entry) {
                foreach ((array) ($entry['detect']['hosts'] ?? []) as $dh) {
                    $dh = \strtolower((string) \strtok((string) $dh, '/'));
                    if ($dh !== '' && ($h === $dh || \str_ends_with((string) $h, '.' . $dh) || \str_ends_with($dh, '.' . $h))) {
                        $byHost[$key] = true;
                    }
                }
            }
        }
        if (\count($byHost) === 1) {
            return (string) \array_key_first($byHost);
        }

        return '';
    }

    /**
     * Preview: one row per catalog service resp. own service (the stronger category wins, cookies merged), kept in
     * StateStore for the apply step.
     *
     * @param list<array<string, mixed>> $services
     *
     * @return array<string, mixed>
     */
    public function preview(string $channel, string $source, array $services): array
    {
        $catalog = ServiceCatalog::catalog();
        $rank = ['necessary' => 0, 'preferences' => 1, 'statistics' => 2, 'marketing' => 3];
        $merged = [];
        foreach ($services as $svc) {
            $key = self::match($svc, $catalog);
            if ($key === 'skip') {
                continue;
            }
            $id = $key !== '' ? 'k:' . $key : 'c:' . \strtolower((string) $svc['name']);
            if (!isset($merged[$id])) {
                $merged[$id] = ['key' => $key, 'svc' => $svc];

                continue;
            }
            $m = &$merged[$id]['svc'];
            if (($rank[$svc['category']] ?? 3) > ($rank[$m['category']] ?? 3)) {
                $m['category'] = $svc['category'];
            }
            $m['cookies'] = \array_merge($m['cookies'], $svc['cookies']);
            $m['hosts'] = \array_values(\array_unique(\array_merge((array) ($m['hosts'] ?? []), (array) ($svc['hosts'] ?? []))));
            unset($m);
        }
        $rows = [];
        $list = [];
        foreach (\array_values($merged) as $i => $m) {
            $list[$i] = $m['svc'];
            $rows[] = [
                'i' => $i,
                'name' => (string) $m['svc']['name'],
                'key' => $m['key'],
                'target' => $m['key'] !== '' ? (string) $catalog[$m['key']]['name'] : '',
                'category' => (string) $m['svc']['category'],
                'cookies' => \count($m['svc']['cookies']),
            ];
        }
        $preview = ['channel' => $channel, 'source' => $source, 'rows' => $rows, 'services' => $list];
        $this->store->set(self::KEY . $channel, $preview, 86400);

        return $preview;
    }

    /**
     * Writes the picked rows into the settings of the channel: catalog keys with category to "services", the rest
     * appended to "customServices" (no duplicates by name).
     *
     * @param list<int> $pick
     *
     * @return array{catalog: int, custom: int}
     */
    public function apply(string $channel, array $pick, Scanner $scanner): array
    {
        $preview = $this->store->get(self::KEY . $channel);
        if (!\is_array($preview)) {
            return ['catalog' => 0, 'custom' => 0];
        }
        $keys = [];
        $cats = [];
        $customs = [];
        foreach ($preview['rows'] as $row) {
            if (!\in_array((int) $row['i'], $pick, true)) {
                continue;
            }
            $svc = $preview['services'][(int) $row['i']];
            if ($row['key'] !== '') {
                $keys[] = (string) $row['key'];
                $cats[(string) $row['key']] = (string) $svc['category'];
            } else {
                $customs[] = [
                    'name' => (string) $svc['name'],
                    'provider' => (string) ($svc['provider'] ?? ''),
                    'category' => (string) $svc['category'],
                    'privacy' => (string) ($svc['privacy'] ?? ''),
                    'cookies' => \array_map(
                        static fn (array $c): array => ['name' => $c['name'], 'type' => $c['type'], 'duration' => $c['duration'], 'purpose' => $c['purpose']],
                        \array_slice($svc['cookies'], 0, 30)
                    ),
                ];
            }
        }
        if ($keys !== []) {
            $scanner->apply($channel, $keys, $cats);
        }
        $added = 0;
        if ($customs !== []) {
            $sc = $channel !== '' ? $channel : null;
            $old = \json_decode((string) ($this->config->get(Settings::PREFIX . 'customServices', $sc) ?? ''), true);
            $list = \is_array($old) ? (isset($old['name']) ? [$old] : \array_values($old)) : [];
            $names = \array_map(static fn ($c): string => \is_array($c) ? \strtolower((string) ($c['name'] ?? '')) : '', $list);
            foreach ($customs as $c) {
                if (!\in_array(\strtolower($c['name']), $names, true)) {
                    $list[] = $c;
                    ++$added;
                }
            }
            $this->config->set(Settings::PREFIX . 'customServices', (string) \json_encode($list, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES), $sc);
        }
        $this->store->delete(self::KEY . $channel);

        return ['catalog' => \count($keys), 'custom' => $added];
    }

    /**
     * Other installed consent/cookie extensions (name, active) – their data is not imported.
     *
     * @return list<array{name: string, label: string, active: bool}>
     */
    public function otherConsentPlugins(): array
    {
        $out = [];
        try {
            $rows = $this->db->fetchAllAssociative('SELECT p.name, p.active, COALESCE(MAX(t.label), \'\') AS label FROM plugin p LEFT JOIN plugin_translation t ON t.plugin_id = p.id GROUP BY p.id');
        } catch (\Throwable) {
            return [];
        }
        foreach ($rows as $r) {
            $n = \strtolower((string) $r['name'] . ' ' . (string) $r['label']);
            if ((string) $r['name'] === 'MignutiConsent') {
                continue;
            }
            foreach (self::OTHER_PLUGINS as $frag) {
                if (\str_contains($n, $frag)) {
                    $out[] = ['name' => (string) $r['name'], 'label' => (string) $r['label'], 'active' => (bool) $r['active']];

                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param array<string, array{name: string, url: string}> $providers
     *
     * @return array{name: string, url: string}|null
     */
    private static function provider(array $providers, string $host): ?array
    {
        for ($h = $host; $h !== '' && \str_contains($h, '.'); $h = (string) \substr($h, (int) \strpos($h, '.') + 1)) {
            if (isset($providers[$h])) {
                return $providers[$h];
            }
        }

        return null;
    }

    /**
     * @return list<mixed>
     */
    private static function jsArray(string $js, string $prop): array
    {
        if (\preg_match('/CookieConsentDialog\.' . \preg_quote($prop, '/') . '\s*=\s*(\[.*?\]);\s*(?:\n|CookieConsent)/s', $js, $m) !== 1) {
            return [];
        }
        $data = \json_decode($m[1], true);

        return \is_array($data) ? \array_values($data) : [];
    }

    private static function norm(string $s): string
    {
        return (string) \preg_replace('/[^a-z0-9]+/', '', \strtolower($s));
    }

    private function client(): Client
    {
        return $this->client ??= new Client();
    }
}
