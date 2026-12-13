<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Support;

/**
 * The shared service catalog (Resources/data/services.catalog – JSON, own extension so that the Store formatter leaves it alone – copied from tools/consent-services by
 * shopware/tools/sync-consent.py – same data as the WordPress plugin and the TYPO3 extension) plus the two settings
 * that use it:
 *  - "services": catalog keys of the services the shop uses, one per line or comma separated, optionally with a
 *    category ("gtm:marketing"); written by the site scan and the import, editable in the plugin settings.
 *  - "customServices": own services as JSON (written by the import for services the catalog does not know).
 * Both only add entries to the dialog tab "Details" – blocking/mirroring stays with Shopware's cookie consent.
 */
final class ServiceCatalog
{
    public const CATEGORIES = ['necessary', 'preferences', 'statistics', 'marketing'];
    private const TYPES = ['cookie', 'localStorage', 'sessionStorage', 'indexedDB'];
    private const MAX_CUSTOM = 50;
    private const MAX_COOKIES = 30;

    /**
     * @var array<string, array<string, mixed>>|null
     */
    private static ?array $catalog = null;

    /**
     * @var array{hash: string, embeds: array<string, array<string, mixed>>}|null
     */
    private static ?array $index = null;

    /**
     * Catalog entries for Shopware: general ones and those marked "shopware" (not WordPress/JTL core entries).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalog(): array
    {
        if (self::$catalog === null) {
            $file = \dirname(__DIR__) . '/Resources/data/services.catalog';
            $data = \is_file($file) ? \json_decode((string) \file_get_contents($file), true) : null;
            $list = \is_array($data) && \is_array($data['services'] ?? null) ? $data['services'] : [];
            self::$catalog = \array_filter(
                $list,
                static fn ($s): bool => \is_array($s) && \in_array((string) ($s['platform'] ?? 'shopware'), ['shopware'], true)
            );
        }

        return self::$catalog;
    }

    /**
     * The catalog entries with iframe prefixes, reduced to what the embed placeholders need. Read on every page, hence a
     * PHP file (OPcache) next to the catalog, built with it by shopware/tools/sync-consent.py.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function embeds(): array
    {
        return self::index()['embeds'];
    }

    /**
     * Short checksum of the catalog file.
     */
    public static function hash(): string
    {
        return self::index()['hash'];
    }

    /**
     * Parses the setting "services": "key" or "key:category"; unknown keys and categories are skipped.
     *
     * @param array<string, mixed>|null $known entries to look the keys up in, null = the whole catalog
     *
     * @return array{keys: list<string>, cats: array<string, string>}
     */
    public static function parse(string $value, ?array $known = null): array
    {
        $list = \preg_split('/[\s,;]+/', (string) \preg_replace('/\s*:\s*/', ':', $value)) ?: [];
        $out = ['keys' => [], 'cats' => []];
        foreach ($list as $entry) {
            $parts = \array_map('trim', \explode(':', \trim($entry), 2));
            $k = \strtolower($parts[0]);
            if ($k === '' || $k === 'mignuti_consent' || !isset(($known ?? self::catalog())[$k])) {
                continue;
            }
            if (!\in_array($k, $out['keys'], true)) {
                $out['keys'][] = $k;
            }
            $cat = \strtolower($parts[1] ?? '');
            if (\in_array($cat, self::CATEGORIES, true)) {
                $out['cats'][$k] = $cat;
            }
        }

        return $out;
    }

    /**
     * Setting value from keys + categories (one "key:category" per line; the category only where it differs from
     * the catalog).
     *
     * @param list<string> $keys
     * @param array<string, string> $cats
     */
    public static function format(array $keys, array $cats): string
    {
        $lines = [];
        foreach ($keys as $k) {
            $def = (string) (self::catalog()[$k]['category'] ?? 'marketing');
            $lines[] = isset($cats[$k]) && $cats[$k] !== $def ? $k . ':' . $cats[$k] : $k;
        }

        return \implode("\n", $lines);
    }

    /**
     * Own services (JSON list of {name, provider, category, purpose, privacy, cookies: [{name, type, duration,
     * purpose}]}); invalid entries are skipped.
     *
     * @return list<array<string, mixed>>
     */
    public static function custom(string $json): array
    {
        $data = \trim($json) !== '' ? \json_decode($json, true) : null;
        if (!\is_array($data)) {
            return [];
        }
        if (isset($data['name'])) {
            $data = [$data];
        }
        $out = [];
        foreach (\array_slice(\array_values($data), 0, self::MAX_CUSTOM) as $row) {
            if (!\is_array($row)) {
                continue;
            }
            $name = self::str($row['name'] ?? '', 100);
            $cat = (string) ($row['category'] ?? '');
            if ($name === '' || !\in_array($cat, self::CATEGORIES, true)) {
                continue;
            }
            $cookies = [];
            foreach (\array_slice(\is_array($row['cookies'] ?? null) ? $row['cookies'] : [], 0, self::MAX_COOKIES) as $c) {
                if (!\is_array($c)) {
                    continue;
                }
                $cn = self::cookieName((string) ($c['name'] ?? ''));
                if ($cn === '') {
                    continue;
                }
                $type = (string) ($c['type'] ?? 'cookie');
                $cookies[] = [$cn, \in_array($type, self::TYPES, true) ? $type : 'cookie', self::str($c['duration'] ?? '', 80), self::str($c['purpose'] ?? '', 300)];
            }
            $out[] = [
                'category' => $cat,
                'n' => $name,
                'p' => self::str($row['provider'] ?? '', 200),
                'u' => self::str($row['purpose'] ?? '', 500),
                'l' => self::url((string) ($row['privacy'] ?? '')),
                'd' => '',
                'x' => self::str($row['country'] ?? '', 60),
                'f' => false,
                'k' => $cookies,
            ];
        }

        return $out;
    }

    /**
     * Dialog rows ("Details") of the configured catalog services and own services, per category.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public static function rows(string $services, string $customJson, string $lang, int $days): array
    {
        $byCat = \array_fill_keys(self::CATEGORIES, []);
        $catalog = self::catalog();
        $parsed = self::parse($services);
        foreach ($parsed['keys'] as $key) {
            $e = $catalog[$key];
            $cat = $parsed['cats'][$key] ?? (string) ($e['category'] ?? 'marketing');
            if (!isset($byCat[$cat])) {
                $cat = 'marketing';
            }
            $cookies = [];
            foreach (\is_array($e['cookies'] ?? null) ? $e['cookies'] : [] as $c) {
                if (!\is_array($c)) {
                    continue;
                }
                $cookies[] = [
                    (string) ($c['name'] ?? ''),
                    (string) ($c['type'] ?? 'cookie'),
                    \str_replace('{days}', (string) $days, self::lang($c['duration'] ?? '', $lang)),
                    self::lang($c['purpose'] ?? '', $lang),
                ];
            }
            $byCat[$cat][] = [
                'n' => (string) ($e['name'] ?? $key),
                'p' => self::lang($e['provider'] ?? '', $lang),
                'u' => self::lang($e['purpose'] ?? '', $lang),
                'l' => self::url((string) ($e['privacy'] ?? '')),
                'd' => self::url((string) ($e['cookieDoc'] ?? '')),
                'x' => (string) ($e['country'] ?? ''),
                'f' => !empty($e['dpf']),
                'k' => $cookies,
            ];
        }
        foreach (self::custom($customJson) as $c) {
            $cat = $c['category'];
            unset($c['category']);
            $byCat[$cat][] = $c;
        }

        return $byCat;
    }

    public static function url(string $url): string
    {
        $url = \trim($url);

        return \preg_match('#^https?://[^\s"<>]+$#i', $url) === 1 ? \mb_substr($url, 0, 500) : '';
    }

    public static function cookieName(string $name): string
    {
        $name = \trim($name);

        return \preg_match('/^[\x21-\x7E]{1,100}$/', $name) === 1 && \strpbrk($name, ';,="\\<>') === false ? $name : '';
    }

    /**
     * @return array{hash: string, embeds: array<string, array<string, mixed>>}
     */
    private static function index(): array
    {
        return self::$index ??= require \dirname(__DIR__) . '/Resources/data/embeds.php';
    }

    private static function lang(mixed $v, string $lang): string
    {
        if (\is_array($v)) {
            return (string) ($v[$lang] ?? $v['en'] ?? '');
        }

        return \is_scalar($v) ? (string) $v : '';
    }

    private static function str(mixed $v, int $max): string
    {
        $v = \is_scalar($v) ? \trim((string) $v) : '';

        return \mb_substr((string) \preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v), 0, $max);
    }
}
