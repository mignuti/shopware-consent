<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Storefront;

use Mignuti\Consent\Support\ServiceCatalog;
use Mignuti\Consent\Support\Settings;

/**
 * 2-click placeholder for embedded third-party content (response filter, see ResponseSubscriber): iframes of YouTube,
 * Vimeo and Google Maps in CMS text elements, product descriptions and other HTML lose their src
 * (→ data-mignuti-src, released by the shared consent script once the category is allowed) and get a placeholder.
 * Shopware's own CMS video elements render no iframe before consent (they wait for the cookie youtube-video /
 * vimeo-video, which shopware-bridge.js sets) and are left alone.
 * The placeholder names the provider, loads the content once on click ("Video laden") and offers to allow the
 * category for good (logged like every other decision). It also links to the content on the provider's site,
 * so visitors and search engines get a working link without any request to the provider.
 * Further iframes come from the service catalog (field "block.iframes": host or host/path prefix, e.g. loom.com/embed,
 * docs.google.com/document): an iframe whose host (compared without a leading "www.") belongs to a catalog entry gets
 * a placeholder labelled with the longest matching prefix (docs.google.com/document → Google Docs, not Google Forms);
 * the category is the one set for the service in the setting "services", otherwise the catalog's. Iframes of unknown
 * hosts stay untouched (no blind blocking).
 */
final class EmbedBlocker
{
    private const PATTERN = '#<iframe\b([^>]*?)\ssrc\s*=\s*(["\'])((?:https?:)?//[^"\']*)\2([^>]*)>((?:(?!<iframe\b).)*?)</iframe>#is';
    /**
     * YouTube, Vimeo and Google Maps (own texts, watch links and categories).
     */
    private const KNOWN = '#^(?:https?:)?//(?:www\.)?'
        . '(?:youtube(?:-nocookie)?\.com/embed/|player\.vimeo\.com/video/|google\.[a-z.]{2,6}/maps/embed|maps\.google\.[a-z.]{2,6}/)#i';

    private const TEXTS = [
        'de' => [
            'youtube' => ['YouTube-Video', 'Google (YouTube)', 'Video laden', 'Auf YouTube ansehen'],
            'vimeo' => ['Vimeo-Video', 'Vimeo', 'Video laden', 'Auf Vimeo ansehen'],
            'maps' => ['Google-Karte', 'Google', 'Karte laden', 'In Google Maps öffnen'],
            'notice' => 'Beim Laden werden Daten an %s übertragen, auch in die USA. Mehr in unserer Datenschutzerklärung.',
            'privacy' => 'Datenschutzerklärung',
            'always' => 'Immer laden (%s erlauben)',
            'newTab' => '(öffnet in neuem Tab)',
            'generic' => ['Inhalt von %s', 'Inhalt laden'],
            'noticeEu' => 'Beim Laden werden Daten an %s übertragen. Mehr in unserer Datenschutzerklärung.',
        ],
        'en' => [
            'youtube' => ['YouTube video', 'Google (YouTube)', 'Load video', 'Watch on YouTube'],
            'vimeo' => ['Vimeo video', 'Vimeo', 'Load video', 'Watch on Vimeo'],
            'maps' => ['Google map', 'Google', 'Load map', 'Open in Google Maps'],
            'notice' => 'Loading it transfers data to %s, also to the USA. More in our privacy policy.',
            'privacy' => 'privacy policy',
            'always' => 'Always load (allow %s)',
            'newTab' => '(opens in a new tab)',
            'generic' => ['Content from %s', 'Load content'],
            'noticeEu' => 'Loading it transfers data to %s. More in our privacy policy.',
        ],
    ];

    /**
     * @param array<string, string> $categories category per embed kind [youtube|vimeo|maps => category]
     * @param array<string, string> $catLabels category labels (texts, key "<cat>Label")
     * @param array<string, array{0: string, 1: string, 2: string, 3: bool}> $prefixes catalog iframe prefixes
     *                                                                                 [prefix => [key, label, category, USA]] (see prefixes())
     */
    public function __construct(
        private readonly string $lang,
        private readonly array $categories,
        private readonly array $catLabels,
        private readonly string $privacyUrl,
        private readonly array $prefixes = [],
    ) {
    }

    /**
     * Iframe prefixes of the service catalog (field "block.iframes"), lowercase and without a leading "www.", with
     * the service key, its name, the category in effect (setting "services" first, then the catalog; only enabled
     * categories, otherwise marketing; "necessary" = never blocked) and whether data goes to the USA.
     *
     * @param array<string, array<string, mixed>> $catalog
     * @param array<string, string> $cats categories from the setting "services" [key => category]
     * @param string $enabled enabled categories as bits (preferences, statistics, marketing), e.g. "111"
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function prefixes(array $catalog, array $cats, string $enabled): array
    {
        $out = [];
        foreach ($catalog as $key => $entry) {
            $patterns = (array) ($entry['block']['iframes'] ?? []);
            if ($patterns === []) {
                continue;
            }
            $cat = (string) ($cats[$key] ?? ($entry['category'] ?? 'marketing'));
            if ($cat !== 'necessary') {
                $i = \array_search($cat, Settings::CATS, true);
                $cat = $i !== false && ($enabled[$i] ?? '0') === '1' ? $cat : 'marketing';
            }
            $usa = \str_contains(\strtoupper((string) ($entry['country'] ?? '')), 'USA') || !empty($entry['dpf']);
            foreach ($patterns as $pattern) {
                $p = (string) \preg_replace('#^www\.#', '', \strtolower(\trim((string) $pattern)));
                if ($p === '' || \str_starts_with($p, '/') || isset($out[$p])) {
                    continue;
                }
                $out[$p] = [(string) $key, (string) ($entry['name'] ?? $key), $cat, $usa];
            }
        }

        return $out;
    }

    /**
     * Catalog service of an iframe URL: the longest matching prefix, otherwise the first entry of its host; null for
     * unknown hosts.
     *
     * @return array{0: string, 1: string, 2: string, 3: bool}|null
     */
    public function service(string $src): ?array
    {
        if ($this->prefixes === []) {
            return null;
        }
        $src = \str_starts_with($src, '//') ? 'https:' . $src : $src;
        $host = (string) \preg_replace('#^www\.#', '', \strtolower((string) \parse_url($src, \PHP_URL_HOST)));
        if ($host === '') {
            return null;
        }
        $target = $host . (string) \parse_url($src, \PHP_URL_PATH);
        $best = '';
        $hostHit = null;
        foreach ($this->prefixes as $p => $row) {
            $h = (string) \strtok($p, '/');
            if ($h !== $host) {
                continue;
            }
            $hostHit ??= $row;
            if (\strlen($p) > \strlen($best) && \str_starts_with($target, $p)) {
                $best = $p;
            }
        }

        return $best !== '' ? $this->prefixes[$best] : $hostHit;
    }

    /**
     * Blocker with the catalog prefixes for the settings of a sales channel.
     *
     * @param array<string, string> $categories category per embed kind [youtube|vimeo|maps => category]
     * @param array<string, string> $catLabels category labels (texts, key "<cat>Label")
     * @param string $services setting "services" (catalog keys, optionally with category)
     * @param string $enabled enabled categories as bits, e.g. "111"
     */
    public static function fromCatalog(string $lang, array $categories, array $catLabels, string $privacyUrl, string $services, string $enabled): self
    {
        $embeds = ServiceCatalog::embeds();

        return new self($lang, $categories, $catLabels, $privacyUrl, self::prefixes($embeds, ServiceCatalog::parse($services, $embeds)['cats'], $enabled));
    }

    public function filter(string $html): string
    {
        if (\stripos($html, '<iframe') === false) {
            return $html;
        }

        return \preg_replace_callback(self::PATTERN, fn (array $m): string => $this->replace($m), $html) ?? $html;
    }

    /**
     * Texts for placeholders the bridge script builds for iframes inserted later by scripts (shopware-bridge.js "C.e").
     *
     * @return array<string, mixed>
     */
    public function jsTexts(): array
    {
        $t = self::TEXTS[$this->lang];
        $out = ['a' => $t['always'], 'c' => [], 'g' => [], 'h' => [], 's' => [], 'gt' => [$t['generic'][0], $t['notice'], $t['noticeEu'], $t['generic'][1]]];
        foreach (['youtube', 'vimeo', 'maps'] as $kind) {
            $out[$kind] = [$t[$kind][0], \sprintf($t['notice'], $t[$kind][1]), $t[$kind][2]];
            $out['g'][$kind === 'maps' ? 'googlemaps' : $kind] = $this->categories[$kind] ?? 'marketing';
        }
        foreach (Settings::CATS as $cat) {
            $out['c'][$cat] = $this->catLabels[$cat . 'Label'] ?? $cat;
        }
        // catalog iframes: h = [prefix => index into s], s = [[key, label, category, USA 1/0], …], gt = text templates
        $index = [];
        foreach ($this->prefixes as $p => [$key, $label, $cat, $usa]) {
            if ($cat === 'necessary') {
                continue;
            }
            if (!isset($index[$key])) {
                $index[$key] = \count($out['s']);
                $out['s'][] = [$key, $label, $cat, $usa ? 1 : 0];
            }
            $out['h'][$p] = $index[$key];
        }

        return $out;
    }

    public static function kind(string $src): string
    {
        return \stripos($src, 'vimeo') !== false ? 'vimeo'
            : (\stripos($src, '/maps') !== false || \stripos($src, 'maps.google') !== false ? 'maps' : 'youtube');
    }

    public static function watchUrl(string $kind, string $src): string
    {
        $path = (string) \parse_url($src, \PHP_URL_PATH);
        if ($kind === 'youtube' && \preg_match('#/embed/([A-Za-z0-9_-]{6,20})#', $path, $mm) === 1) {
            return 'https://www.youtube.com/watch?v=' . $mm[1];
        }
        if ($kind === 'vimeo' && \preg_match('#/video/(\d{3,15})#', $path, $mm) === 1) {
            return 'https://vimeo.com/' . $mm[1];
        }
        if ($kind === 'maps') {
            // Search or place embeds (?q=…) → the same query on google.com/maps; "pb" embeds have no public
            // counterpart → the embed URL itself (a full map page). Only requested when the visitor clicks.
            \parse_str((string) \parse_url($src, \PHP_URL_QUERY), $q);
            if (\is_string($q['q'] ?? null) && $q['q'] !== '') {
                return 'https://www.google.com/maps?q=' . \rawurlencode(\mb_substr($q['q'], 0, 300));
            }

            return \preg_match('#^https://(?:www\.)?google\.[a-z.]{2,6}/maps/embed\?pb=[^\s"<>]+$#i', $src) === 1 ? $src : '';
        }

        return '';
    }

    /**
     * @param array<int, string> $m
     */
    private function replace(array $m): string
    {
        $before = $m[1];
        $after = $m[4];
        if (\stripos($before . $after, 'data-mignuti-src') !== false || \stripos($before . $after, 'data-mig-cs-skip') !== false) {
            return $m[0];
        }
        $src = \html_entity_decode($m[3], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $src = \str_starts_with($src, '//') ? 'https:' . $src : $src;
        $t = self::TEXTS[$this->lang];
        $noticeText = $t['notice'];
        if (\preg_match(self::KNOWN, $src) === 1) {
            $kind = self::kind($src);
            $item = $kind === 'maps' ? 'googlemaps' : $kind;
            $cat = $this->categories[$kind] ?? 'marketing';
            [$title, $provider, $load, $watch] = $t[$kind];
            $watchUrl = self::watchUrl($kind, $src);
        } else {
            $svc = $this->service($src);
            if ($svc === null) {
                return $m[0]; // unknown host: untouched
            }
            [$item, $provider, $cat, $usa] = $svc;
            $title = \sprintf($t['generic'][0], $provider);
            $load = $t['generic'][1];
            $watch = '';
            $watchUrl = '';
            $noticeText = $usa ? $t['notice'] : $t['noticeEu'];
        }
        if ($cat === 'necessary') {
            return $m[0];
        }
        $catName = $this->catLabels[$cat . 'Label'] ?? $cat;
        $e = static fn (string $v): string => \htmlspecialchars($v, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $notice = $e(\sprintf($noticeText, $provider));
        if ($this->privacyUrl !== '') {
            $notice = \str_replace($e($t['privacy']), '<a href="' . $e($this->privacyUrl) . '">' . $e($t['privacy']) . '</a>', $notice);
        }

        return '<div class="mig-cs-embed" data-mig-cs-item="' . $e($item) . '" data-nosnippet>'
            . '<div class="mig-cs-embed__ph mig-consent-optout-' . $cat . '">'
            . '<p><strong>' . $e($title) . '</strong></p>'
            . '<p>' . $notice . '</p>'
            . '<button type="button" class="mig-cs-embed__btn" data-mig-cs-load>' . $e($load) . '</button>'
            . '<p><button type="button" class="mig-cs-embed__link" data-mig-cs-allow="' . $cat . '">' . $e(\sprintf($t['always'], $catName)) . '</button>'
            . ($watchUrl !== '' ? ' · <a href="' . $e($watchUrl) . '" target="_blank" rel="noopener">' . $e($watch)
                . '<span class="mig-consent-sr"> ' . $e($t['newTab']) . '</span></a>' : '')
            . '</p></div>'
            . '<div class="mig-consent-optin-' . $cat . '">'
            . '<iframe' . $before . ' data-mignuti-src="' . $e($src) . '" data-mignuti-consent="' . $cat . '"' . $after . '>' . $m[5] . '</iframe>'
            . '</div></div>';
    }
}
