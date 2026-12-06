<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Storefront;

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
 */
final class EmbedBlocker
{
    private const PATTERN = '#<iframe\b([^>]*?)\ssrc\s*=\s*(["\'])((?:https?:)?//(?:www\.)?'
        . '(?:youtube(?:-nocookie)?\.com/embed/|player\.vimeo\.com/video/|google\.[a-z.]{2,6}/maps/embed|maps\.google\.[a-z.]{2,6}/)'
        . '[^"\']*)\2([^>]*)>(.*?)</iframe>#is';

    private const TEXTS = [
        'de' => [
            'youtube' => ['YouTube-Video', 'Google (YouTube)', 'Video laden', 'Auf YouTube ansehen'],
            'vimeo' => ['Vimeo-Video', 'Vimeo', 'Video laden', 'Auf Vimeo ansehen'],
            'maps' => ['Google-Karte', 'Google', 'Karte laden', 'In Google Maps öffnen'],
            'notice' => 'Beim Laden werden Daten an %s übertragen, auch in die USA. Mehr in unserer Datenschutzerklärung.',
            'privacy' => 'Datenschutzerklärung',
            'always' => 'Immer laden (%s erlauben)',
            'newTab' => '(öffnet in neuem Tab)',
        ],
        'en' => [
            'youtube' => ['YouTube video', 'Google (YouTube)', 'Load video', 'Watch on YouTube'],
            'vimeo' => ['Vimeo video', 'Vimeo', 'Load video', 'Watch on Vimeo'],
            'maps' => ['Google map', 'Google', 'Load map', 'Open in Google Maps'],
            'notice' => 'Loading it transfers data to %s, also to the USA. More in our privacy policy.',
            'privacy' => 'privacy policy',
            'always' => 'Always load (allow %s)',
            'newTab' => '(opens in a new tab)',
        ],
    ];

    /**
     * @param array<string, string> $categories category per embed kind [youtube|vimeo|maps => category]
     * @param array<string, string> $catLabels category labels (texts, key "<cat>Label")
     */
    public function __construct(
        private readonly string $lang,
        private readonly array $categories,
        private readonly array $catLabels,
        private readonly string $privacyUrl,
    ) {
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
        $out = ['a' => $t['always'], 'c' => [], 'g' => []];
        foreach (['youtube', 'vimeo', 'maps'] as $kind) {
            $out[$kind] = [$t[$kind][0], \sprintf($t['notice'], $t[$kind][1]), $t[$kind][2]];
            $out['g'][$kind === 'maps' ? 'googlemaps' : $kind] = $this->categories[$kind] ?? 'marketing';
        }
        foreach (Settings::CATS as $cat) {
            $out['c'][$cat] = $this->catLabels[$cat . 'Label'] ?? $cat;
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
        $kind = self::kind($src);
        $item = $kind === 'maps' ? 'googlemaps' : $kind;
        $cat = $this->categories[$kind] ?? 'marketing';
        if ($cat === 'necessary') {
            return $m[0];
        }
        $t = self::TEXTS[$this->lang];
        [$title, $provider, $load, $watch] = $t[$kind];
        $watchUrl = self::watchUrl($kind, $src);
        $catName = $this->catLabels[$cat . 'Label'] ?? $cat;
        $e = static fn (string $v): string => \htmlspecialchars($v, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        $notice = $e(\sprintf($t['notice'], $provider));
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
