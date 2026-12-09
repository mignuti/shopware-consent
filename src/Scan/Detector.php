<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Scan;

/**
 * Finds catalog services and other third-party hosts in the HTML of a page (site scan, WORD-124). Framework-free;
 * the same rules as the WordPress plugin (field "detect" of Resources/data/services.catalog): hosts (host or
 * host/path prefix, subdomains and "www." included, most specific rule wins) and regex patterns against the HTML
 * without link targets.
 */
final class Detector
{
    private const KNOWN = [
        'fonts.googleapis.com' => 'Google Fonts',
        'fonts.gstatic.com' => 'Google Fonts',
        'gravatar.com' => 'Gravatar',
        'use.typekit.net' => 'Adobe Fonts',
        'use.fontawesome.com' => 'Font Awesome',
        'cdnjs.cloudflare.com' => 'cdnjs (Cloudflare)',
        'cdn.jsdelivr.net' => 'jsDelivr',
        'unpkg.com' => 'unpkg',
        'code.jquery.com' => 'jQuery CDN',
        'www.google.com' => 'Google (reCAPTCHA?)',
        'www.gstatic.com' => 'Google (reCAPTCHA?)',
        'consent.cookiebot.com' => 'Cookiebot',
        'consentcdn.cookiebot.com' => 'Cookiebot',
    ];

    /**
     * @param array<string, array{hosts: list<string>, patterns: list<string>}> $rules
     */
    public function __construct(private readonly array $rules, private readonly string $selfHost)
    {
    }

    /**
     * Rules from the catalog.
     *
     * @param array<string, array<string, mixed>> $catalog
     *
     * @return array<string, array{hosts: list<string>, patterns: list<string>}>
     */
    public static function rules(array $catalog): array
    {
        $out = [];
        foreach ($catalog as $key => $entry) {
            $d = $entry['detect'] ?? null;
            if (!\is_array($d)) {
                continue;
            }
            $out[(string) $key] = [
                'hosts' => array_values(array_map(static fn ($h): string => strtolower((string) $h), (array) ($d['hosts'] ?? []))),
                'patterns' => array_values(array_map('strval', (array) ($d['patterns'] ?? []))),
            ];
        }

        return $out;
    }

    /**
     * Services and unknown hosts of one page. Per resource URL the most specific host rule wins (longest host +
     * path prefix, 1.1.1): a script on cdn.jsdelivr.net/npm/friendly-challenge counts for Friendly Captcha only, not
     * also for jsDelivr. Equally specific rules of several services are narrowed down by their patterns on the URL.
     * Hosts compare without "www."; a rule path may carry a query (apis.google.com/js/platform.js?onload=…).
     * Patterns run on the page without link targets (<a href>, preconnect/dns-prefetch hints), see scanText().
     *
     * @return array{services: array<string, string>, hosts: array<string, string>} key => evidence, host => label
     */
    public function detect(string $html): array
    {
        $self = self::bareHost($this->selfHost);
        $text = self::scanText($html);
        $services = [];
        $hosts = [];
        $pending = [];
        foreach (self::resourceUrls($html) as $url) {
            $host = strtolower((string) parse_url($url, \PHP_URL_HOST));
            $bare = self::bareHost($host);
            if ($bare === '' || $bare === $self || str_ends_with($bare, '.' . $self)) {
                continue;
            }
            $path = strtolower((string) parse_url($url, \PHP_URL_PATH));
            $query = (string) parse_url($url, \PHP_URL_QUERY);
            $full = $path . ($query !== '' ? '?' . strtolower($query) : '');
            $best = 0;
            $winners = [];
            foreach ($this->rules as $key => $rule) {
                foreach ($rule['hosts'] as $needle) {
                    $parts = explode('/', $needle, 2);
                    $nh = self::bareHost($parts[0]);
                    $np = isset($parts[1]) ? '/' . $parts[1] : '';
                    if ($nh === '' || ($bare !== $nh && !str_ends_with($bare, '.' . $nh))) {
                        continue;
                    }
                    if ($np !== '' && !str_starts_with(str_contains($np, '?') ? $full : $path, $np)) {
                        continue;
                    }
                    $score = \strlen($nh) + \strlen($np) * 2; // a path prefix is more specific than a sub domain
                    if ($score > $best) {
                        $best = $score;
                        $winners = [];
                    }
                    if ($score === $best) {
                        $winners[(string) $key] = $host . $np;
                    }
                }
            }
            if (\count($winners) > 1) {
                $byPattern = array_filter($winners, fn ($ev, $key): bool => $this->explains((string) $key, $url), \ARRAY_FILTER_USE_BOTH);
                $winners = $byPattern !== [] ? $byPattern : $winners;
            }
            foreach ($winners as $key => $evidence) {
                $services[$key] ??= $evidence;
            }
            if ($winners === []) {
                $pending[$host][] = $url;
            }
        }
        foreach ($this->rules as $key => $rule) {
            if (isset($services[$key])) {
                continue;
            }
            foreach ($rule['patterns'] as $pattern) {
                if (@preg_match(self::re($pattern), $text, $m) === 1) {
                    $services[$key] = mb_substr($m[0], 0, 80);
                    break;
                }
            }
        }
        // A URL that no host rule took and no pattern of a found service explains (gtag.js?id=G-… is explained by
        // Google Analytics, connect.facebook.net/…/fbevents.js by the Meta Pixel) is an unknown host.
        foreach ($pending as $host => $urls) {
            foreach ($urls as $url) {
                $explained = false;
                foreach (array_keys($services) as $key) {
                    if ($this->explains((string) $key, $url)) {
                        $explained = true;
                        break;
                    }
                }
                if (!$explained) {
                    $hosts[$host] = self::label($host);
                    break;
                }
            }
        }

        return ['services' => $services, 'hosts' => $hosts];
    }

    /**
     * The page as the patterns see it: link targets removed (href of <a>/<area> – a normal link to a booking page
     * is no embed) and <link> hints that load nothing (preconnect, dns-prefetch, canonical …) dropped.
     */
    public static function scanText(string $html): string
    {
        $out = preg_replace_callback('#<(?:a|area)\b[^>]*>#i', static fn (array $m): string => (string) preg_replace('#\shref\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $m[0]), $html) ?? $html;
        $out = preg_replace_callback('#<link\b[^>]*>#i', static fn (array $m): string => self::linkLoads($m[0]) ? $m[0] : '', $out) ?? $out;

        return $out;
    }

    /**
     * Does a <link> tag load its target? Only stylesheets, icons, modulepreload and preload of scripts, styles and
     * fonts – preconnect / dns-prefetch only open a connection and never count.
     */
    public static function linkLoads(string $tag): bool
    {
        $attr = static function (string $name) use ($tag): string {
            return preg_match('#\s' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))#i', $tag, $m) === 1
                ? strtolower(trim(($m[1] ?? '') . ($m[2] ?? '') . ($m[3] ?? '')))
                : '';
        };
        foreach (preg_split('/\s+/', $attr('rel')) ?: [] as $rel) {
            if ($rel === 'stylesheet' || $rel === 'modulepreload' || ($rel !== '' && str_ends_with($rel, 'icon'))) {
                return true;
            }
            if ($rel === 'preload' && \in_array($attr('as'), ['script', 'style', 'font'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Absolute URLs the page loads: src/href/data of embedding tags (not <a>; <link> only when it loads something,
     * see linkLoads()), original URLs kept in placeholders (data-src, data-mc-src, data-embed-src) and @import /
     * url() in style blocks.
     *
     * @return list<string>
     */
    public static function resourceUrls(string $html): array
    {
        $urls = [];
        if (preg_match_all('#<(script|iframe|frame|link|img|source|video|audio|embed|object|track|input)\b[^>]*>#i', $html, $tags, \PREG_SET_ORDER)) {
            foreach ($tags as $tag) {
                if (strtolower($tag[1]) === 'link' && !self::linkLoads($tag[0])) {
                    continue;
                }
                if (preg_match_all('#\s(?:src|href|data|poster|data-src|data-mc-src|data-mignuti-src|data-embed-src|data-cookieblock-src)\s*=\s*(["\'])(.*?)\1#is', $tag[0], $m)) {
                    array_push($urls, ...$m[2]);
                }
            }
        }
        if (preg_match_all('#\sdata-(?:embed-src|mc-src|mignuti-src|cookieblock-src)\s*=\s*(["\'])(.*?)\1#is', $html, $m)) {
            array_push($urls, ...$m[2]);
        }
        if (preg_match_all('#<style\b[^>]*>(.*?)</style>#is', $html, $styles)) {
            foreach ($styles[1] as $css) {
                if (preg_match_all('#(?:@import\s+(?:url\()?|url\()\s*["\']?((?:https?:)?//[^"\')\s]+)#i', $css, $m)) {
                    array_push($urls, ...$m[1]);
                }
            }
        }
        $out = [];
        foreach ($urls as $u) {
            $u = trim(html_entity_decode((string) $u, \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
            if (str_starts_with($u, '//')) {
                $u = 'https:' . $u;
            }
            if (preg_match('#^https?://#i', $u) === 1) {
                $out[$u] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * Does a pattern of the service match this URL?
     */
    private function explains(string $key, string $url): bool
    {
        foreach ($this->rules[$key]['patterns'] ?? [] as $pattern) {
            if (@preg_match(self::re($pattern), $url) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function bareHost(string $host): string
    {
        return (string) preg_replace('/^www\./', '', strtolower(trim($host, '. ')));
    }

    private static function re(string $pattern): string
    {
        return '#' . str_replace('#', '\#', $pattern) . '#';
    }

    private static function label(string $host): string
    {
        foreach (self::KNOWN as $h => $label) {
            if ($host === $h || str_ends_with($host, '.' . $h)) {
                return $label;
            }
        }

        return '';
    }
}
