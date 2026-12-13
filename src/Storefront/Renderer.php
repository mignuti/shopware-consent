<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Storefront;

use Mignuti\Consent\Support\Ci;
use Mignuti\Consent\Support\Settings;
use Mignuti\Consent\Support\Texts;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Frontend output, handed to the storefront template as the Twig variable "mignutiConsent" (StorefrontSubscriber):
 *  - head:    inline snippet before any other script (Google Consent Mode v2 default, <html> classes of the decision), a
 *             few critical CSS rules (Shopware's own banner hidden, embed placeholders),
 *  - body:    banner, settings dialog, floating button and the JSON configuration for the shared script
 *             (mignuti-consent.min.js, same file as in typo3/mignuti_consent) and shopware-bridge.js,
 *  - scripts: preload hint for the banner stylesheet and one deferred script at the end of <body> (shared script + bridge,
 *             built by shopware/tools/sync-consent.py).
 * Every value is validated in Settings and escaped here. No external resources.
 */
final class Renderer
{
    /**
     * Inline head snippet, always output; same text as typo3/mignuti_consent Renderer::CONSENT_MODE_JS (its SHA-256 is
     * in the README for a CSP). Variable parts come from data attributes: data-v (version), data-c (enabled
     * categories), data-g (Google Consent Mode on), data-o (Cookiebot class prefix "cookieconsent-" too).
     *  1. Google Consent Mode v2 default (+ update for returning visitors), only with data-g,
     *  2. <html> classes mig-cd (decided) / mig-cp, mig-cs, mig-cm (category allowed) and a constructed style sheet that
     *     hides opt-out / opt-in elements before <body> is parsed (no layout shift).
     * data-css (stylesheet preload) is not used here: the preload sits at the end of <body> (see render()).
     * Cookie format: version|id|bits|time; a malformed cookie counts as undecided.
     */
    public const CONSENT_MODE_JS = '(function(w,d){var s=d.currentScript,a=function(n){return s.getAttribute(\'data-\'+n)||\'\'},v=a(\'v\'),e=a(\'c\'),h=d.documentElement,'
        . 'm=d.cookie.match(/(?:^|; )mignuti_consent=([^;]*)/),c=[],D=\'denied\',G=\'granted\',k=[\'preferences\',\'statistics\',\'marketing\'],P=[\'mig-consent-\'],r=\'\',o,i,j,p,l,x;'
        . 'try{c=m?decodeURIComponent(m[1]).split(\'|\'):[]}catch(z){}'
        . 'o=c[0]===v&&/^[a-f0-9]{32}$/.test(c[1]||\'\')&&/^[01]{3}$/.test(c[2]||\'\');'
        . 'function f(i){return o&&c[2].charAt(i)===\'1\'&&e.charAt(i)===\'1\'}function y(i){return f(i)?G:D}'
        . 'if(a(\'g\')){x=function(){(w.dataLayer=w.dataLayer||[]).push(arguments)};w.gtag=w.gtag||x;'
        . 'x(\'consent\',\'default\',{ad_storage:D,ad_user_data:D,ad_personalization:D,analytics_storage:D,functionality_storage:D,personalization_storage:D,security_storage:G,wait_for_update:500});'
        . 'if(o)x(\'consent\',\'update\',{ad_storage:y(2),ad_user_data:y(2),ad_personalization:y(2),analytics_storage:y(1),functionality_storage:y(0),personalization_storage:y(0)})}'
        . 'if(o)h.className+=\' mig-cd\';if(a(\'o\'))P.push(\'cookieconsent-\');'
        . 'for(j=0;j<P.length;j++){p=\'.\'+P[j];r+=p+\'optout-necessary{display:none!important}\';'
        . 'for(i=0;i<3;i++){l=\'.mig-c\'+k[i].charAt(0);r+=l+\' \'+p+\'optout-\'+k[i]+\'{display:none!important}html:not(\'+l+\') \'+p+\'optin-\'+k[i]+\'{display:none!important}\'}}'
        . 'for(i=0;i<3;i++)if(f(i))h.className+=\' mig-c\'+k[i].charAt(0);'
        . 'try{l=new CSSStyleSheet();l.replaceSync(r);d.adoptedStyleSheets=d.adoptedStyleSheets.concat(l)}catch(z){}'
        . 'if(!o&&a(\'css\')){l=d.createElement(\'link\');l.rel=\'preload\';l.as=\'style\';l.href=a(\'css\');d.head.appendChild(l)}'
        . '})(window,document);';

    public const JSON_FLAGS = \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_HEX_APOS | \JSON_HEX_QUOT | \JSON_UNESCAPED_SLASHES
        | \JSON_UNESCAPED_UNICODE;

    /**
     * Critical rules that must apply before the deferred stylesheet arrives: Shopware's own cookie bar stays hidden,
     * embed placeholders have their size.
     */
    private const CRITICAL_CSS = '.cookie-permission-container{display:none!important}'
        . '.mig-cs-embed{position:relative;display:block;width:100%;max-width:100%}'
        . '.mig-cs-embed>.mig-consent-optin-marketing,.mig-cs-embed>.mig-consent-optin-statistics,'
        . '.mig-cs-embed>.mig-consent-optin-preferences{display:none}'
        // returning visitors with consent (classes of the head snippet): content in place at once, no layout shift
        . '.mig-cm .mig-cs-embed>.mig-consent-optin-marketing,.mig-cs .mig-cs-embed>.mig-consent-optin-statistics,'
        . '.mig-cp .mig-cs-embed>.mig-consent-optin-preferences{display:block}'
        . '.mig-cs-embed__ph{box-sizing:border-box;display:flex;flex-direction:column;justify-content:center;align-items:center;'
        . 'gap:.75rem;min-height:12rem;aspect-ratio:16/9;padding:1.25rem;text-align:center;background:#f2f4f3;color:#1a1a1a;'
        . 'border:1px solid #d5dad8;border-radius:6px;font-size:.95rem;line-height:1.45}'
        . '.mig-cs-embed__ph p{margin:0;max-width:34rem}.mig-cs-embed__ph a{color:inherit;text-decoration:underline}'
        . '.mig-cs-embed__btn{min-height:44px;padding:.6rem 1.2rem;border:0;border-radius:6px;cursor:pointer;font:inherit;'
        . 'font-weight:600;background:var(--mig-cs-accent,#0f6b5c);color:var(--mig-cs-on-accent,#fff)}'
        . '.mig-cs-embed__link{min-height:44px;padding:.5rem .25rem;border:0;background:none;font:inherit;color:inherit;'
        . 'text-decoration:underline;cursor:pointer}'
        . '.mig-cs-embed__btn:focus-visible,.mig-cs-embed__link:focus-visible,.mig-cs-embed__ph a:focus-visible'
        . '{outline:3px solid #1a1a1a;outline-offset:2px}'
        . '.mig-cs-embed .mig-consent-sr{position:absolute!important;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;'
        . 'clip:rect(0,0,0,0);white-space:nowrap;border:0}'
        . '.mig-cs-embed>.mig-consent-optin-marketing iframe,.mig-cs-embed>.mig-consent-optin-statistics iframe,'
        . '.mig-cs-embed>.mig-consent-optin-preferences iframe{max-width:100%}'
        // cookie table: Bootstrap greys <caption> (--bs-secondary-color, below 4.5:1 in 6.5) – keep the text colour
        . '.mig-consent-table__table caption{color:inherit}';

    private const ASSET_BASE = 'bundles/mignuticonsent/storefront/';

    public function __construct(
        private readonly CookieMap $map,
        private readonly Catalog $catalog,
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $router,
        private readonly Packages $packages,
    ) {
    }

    /**
     * @param array<string, mixed> $s settings
     * @param array{privacy: string, imprint: string} $pages CMS page IDs of the shop's privacy / imprint page
     * @param bool $legal the current page is the privacy policy or the imprint: no banner there (the visitor can read
     *                    them first); the dialog stays available through links to #consent-settings
     *
     * @return array{head: string, body: string, scripts: string, embeds: ?EmbedBlocker}|null
     */
    public function render(array $s, string $lang, array $pages, bool $legal = false): ?array
    {
        if (!$s['active']) {
            return null;
        }
        $t = $this->texts($lang);
        $f = Texts::FIXED[$lang];
        $cookies = $this->map->cookies((string) $s['map']);
        $links = $this->links($s, $t, $pages);
        $blocker = $this->blocker($s, $lang, $t, $cookies, $links['privacyUrl']);

        // --- head
        $fill = Ci::fill($s['accent']);
        $head = '<script data-v="' . $this->e($s['version']) . '" data-c="' . $s['cats'] . '"'
            . ($s['consentMode'] ? ' data-g="1"' : '') . ($s['compat'] ? ' data-o="1"' : '') . '>' . self::CONSENT_MODE_JS . '</script>'
            . '<style id="mig-consent-critical">' . self::CRITICAL_CSS
            . ':root{--mig-cs-accent:' . $fill . ';--mig-cs-on-accent:' . Ci::on($fill) . '}</style>';

        // --- body (without the banner element the shared script shows nothing until the dialog is opened by a link)
        $h = $legal ? '' : '<div id="mig-consent-banner" class="mig-consent-banner mig-consent-layout-' . $s['layout'] . '" role="region" aria-label="'
            . $this->e($f['region']) . '" tabindex="-1" data-nosnippet hidden>'
            . '<div class="mig-consent-banner__body">'
            . '<h2 class="mig-consent-banner__title">' . $this->e($t['bannerTitle']) . '</h2>'
            . '<p class="mig-consent-banner__text">' . $this->e($t['bannerText']) . ($links['html'] !== '' ? ' ' . $links['html'] : '') . '</p>'
            . '</div><div class="mig-consent-banner__actions">'
            . '<button type="button" class="mig-consent-btn" data-mc="accept">' . $this->e($t['accept']) . '</button>'
            . '<button type="button" class="mig-consent-btn" data-mc="reject">' . $this->e($t['reject']) . '</button>'
            . '<button type="button" class="mig-consent-btn" data-mc="settings" aria-haspopup="dialog" aria-expanded="false">'
            . $this->e($t['settings']) . '</button>'
            . '</div></div>';

        $h .= '<div id="mig-consent-modal" class="mig-consent-modal" role="dialog" aria-modal="true" aria-labelledby="mig-consent-modal-title"'
            . ' aria-describedby="mig-consent-modal-desc" data-nosnippet hidden>'
            . '<div class="mig-consent-modal__backdrop" data-mc="close"></div>'
            . '<div class="mig-consent-modal__dialog">'
            . '<button type="button" class="mig-consent-modal__close" data-mc="close" aria-label="' . $this->e($f['close'])
            . '"><span aria-hidden="true">&times;</span></button>'
            . '<h2 class="mig-consent-modal__title" id="mig-consent-modal-title">' . $this->e($t['dialogTitle']) . '</h2>'
            . '<form data-mc-form>'
            . $this->tabs($f)
            . '<div class="mig-consent-panel" role="tabpanel" id="mig-consent-panel-consent" aria-labelledby="mig-consent-tab-consent">'
            . '<p class="mig-consent-modal__text" id="mig-consent-modal-desc">' . $this->e($t['dialogText']) . '</p>'
            . '<fieldset class="mig-consent-options"><legend class="mig-consent-sr">' . $this->e($f['legend']) . '</legend>'
            . $this->option('', $t['necessaryLabel'], $t['necessaryDesc']);
        foreach (Settings::CATS as $i => $cat) {
            if ($s['cats'][$i] === '1') {
                $h .= $this->option($cat, $t[$cat . 'Label'], $t[$cat . 'Desc']);
            }
        }
        $h .= '</fieldset></div>'
            . '<div class="mig-consent-panel" role="tabpanel" id="mig-consent-panel-details" aria-labelledby="mig-consent-tab-details" tabindex="0" hidden>'
            . '<div class="mig-consent-details" data-mc-details data-error="' . $this->e($f['loadError']) . '"><p>' . $this->e($f['loading'])
            . '</p></div></div>'
            . '<div class="mig-consent-panel" role="tabpanel" id="mig-consent-panel-about" aria-labelledby="mig-consent-tab-about" tabindex="0" hidden>'
            . '<div class="mig-consent-about" data-mc-about><p>' . $this->e($f['loading']) . '</p></div></div>'
            . '<div class="mig-consent-modal__actions">'
            . '<button type="submit" class="mig-consent-btn">' . $this->e($t['save']) . '</button>'
            . '<button type="button" class="mig-consent-btn" data-mc="accept">' . $this->e($t['acceptAll']) . '</button>'
            . '<button type="button" class="mig-consent-btn" data-mc="reject">' . $this->e($t['rejectAll']) . '</button>'
            . '</div></form>'
            . '<div class="mig-consent-modal__meta"><p class="mig-consent-idbox" data-mc-idbox hidden><span data-mc-id hidden></span> '
            . '<button type="button" class="mig-consent-copy" data-mc-copy data-done="' . $this->e($f['copied']) . '"><span data-mc-copy-label aria-live="polite">'
            . $this->e($f['copy']) . '</span></button></p>'
            . ($links['html'] !== '' ? '<p class="mig-consent-modal__links">' . $links['html'] . '</p>' : '') . '</div>'
            . '</div></div>';

        if ($s['fab']) {
            $h .= '<button type="button" id="mig-consent-fab" class="mig-consent-fab" data-mc="open" aria-haspopup="dialog" aria-expanded="false" aria-label="'
                . $this->e($f['fabAria']) . '" hidden>'
                . '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2 4 5v6c0 5.25 3.4 9.74 8 11 4.6-1.26 8-5.75 8-11V5l-8-3Zm0 2.18 6 2.25V11c0 4.2-2.63 7.86-6 8.93C8.63 18.86 6 15.2 6 11V6.43l6-2.25Z"/></svg>'
                . '<span class="mig-consent-fab__label">' . $this->e($t['fabLabel']) . '</span></button>';
        }

        $radius = Ci::RADII[$s['radius']];
        $config = [
            'v' => $s['version'],
            'c' => $s['cats'],
            'd' => $s['days'],
            'l' => $s['log'] ? $this->router->generate('frontend.mignuti-consent.log') : '',
            'cb' => $s['compat'] ? 1 : 0,
            'cm' => $s['consentMode'] ? 1 : 0,
            'css' => $this->asset('mignuti-consent.min.css'),
            'sc' => $s['scheme'],
            'ci' => [
                'light' => Ci::vars($s['accent'], 'light', $radius),
                'dark' => Ci::vars($s['accent'], 'dark', $radius),
            ],
            't' => ['saved' => $f['saved'], 'id' => $f['idLabel'], 'change' => $f['change']],
            'sv' => $this->router->generate('frontend.mignuti-consent.services', ['h' => $this->catalog->version($s, $lang, $t), 'l' => $lang]),
            'u' => $s['unclassified'] ? $this->router->generate('frontend.mignuti-consent.unclassified') : '',
            'ue' => 0,
        ];
        $bridge = [
            'v' => $s['version'],
            'c' => $s['cats'],
            'd' => $s['days'],
            'k' => (object) \array_map(static fn (array $c): array => [$c['cat'], $c['value'], $c['exp']], $cookies),
        ];
        if ($blocker !== null) {
            $bridge['e'] = $blocker->jsTexts();
        }
        $json = \json_encode($config, self::JSON_FLAGS);
        $json2 = \json_encode($bridge, self::JSON_FLAGS);
        if (!\is_string($json) || !\is_string($json2)) {
            return null;
        }
        $h .= '<script type="application/json" id="mig-consent-config">' . $json . '</script>'
            . '<script type="application/json" id="mig-consent-sw">' . $json2 . '</script>';

        return [
            'head' => $head,
            'body' => $h,
            // Banner stylesheet requested by the parser (not render-blocking) at the end of <body>, next to the script:
            // without the hint Lighthouse chains "deferred script → stylesheet" in front of the LCP; in <head> it
            // competed with the theme stylesheet (FCP +0.3 s in the simulation).
            'scripts' => '<link rel="preload" href="' . $this->e($this->asset('mignuti-consent.min.css')) . '" as="style">'
                . '<script defer src="' . $this->e($this->asset('mignuti-consent-shopware.min.js')) . '"></script>',
            'embeds' => $blocker,
        ];
    }

    /**
     * Only the embed filter – for AJAX fragments, which get no banner.
     *
     * @param array<string, mixed> $s settings
     * @param array{privacy: string, imprint: string} $pages
     */
    public function embeds(array $s, string $lang, array $pages): ?EmbedBlocker
    {
        $t = $this->texts($lang);

        return $this->blocker($s, $lang, $t, $this->map->cookies((string) $s['map']), $this->links($s, $t, $pages)['privacyUrl']);
    }

    /**
     * Cookie table for the privacy policy (WORD-126): replaces the marker [mignuti_consent_table] in CMS texts;
     * [mignuti_consent_table text="yes"] adds the text block per service, button="no" drops the settings button.
     */
    public function table(array $s, string $lang, bool $withText, bool $withButton): string
    {
        $payload = $this->catalog->payload($s, $lang, $this->texts($lang));

        return CookieTable::render($payload, $lang, $withText, $withButton, $this->asset('mignuti-consent-table.min.css'));
    }

    /**
     * Texts of the current language: snippet "mignutiConsent.<key>" (editable in Settings → Snippets), else default.
     *
     * @return array<string, string>
     */
    public function texts(string $lang): array
    {
        $out = Texts::DEFAULTS[$lang];
        foreach (Texts::KEYS as $key) {
            $id = 'mignutiConsent.' . $key;
            try {
                $v = $this->translator->trans($id);
            } catch (\Throwable) {
                continue;
            }
            if ($v !== $id && \trim($v) !== '') {
                $out[$key] = \mb_substr(\trim($v), 0, \in_array($key, Texts::LONG, true) ? 4000 : 200);
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $s settings
     * @param array<string, string> $t texts
     * @param array<string, mixed> $cookies CookieMap::cookies()
     */
    private function blocker(array $s, string $lang, array $t, array $cookies, string $privacyUrl): ?EmbedBlocker
    {
        if (!$s['embeds']) {
            return null;
        }
        $categories = [
            'youtube' => CookieMap::embedCategory('youtube', $cookies),
            'vimeo' => CookieMap::embedCategory('vimeo', $cookies),
            'maps' => 'marketing',
        ];

        return EmbedBlocker::fromCatalog($lang, $categories, $t, $privacyUrl, (string) $s['services'], (string) $s['cats']);
    }

    /**
     * @param array<string, string> $f
     */
    private function tabs(array $f): string
    {
        $out = '<div class="mig-consent-tabs" role="tablist" aria-label="' . $this->e($f['tabs']) . '">';
        foreach (['consent' => 'tabConsent', 'details' => 'tabDetails', 'about' => 'tabAbout'] as $id => $key) {
            $first = $id === 'consent';
            $out .= '<button type="button" class="mig-consent-tab" role="tab" id="mig-consent-tab-' . $id . '" aria-controls="mig-consent-panel-' . $id . '"'
                . ' aria-selected="' . ($first ? 'true' : 'false') . '" tabindex="' . ($first ? '0' : '-1') . '">' . $this->e($f[$key]) . '</button>';
        }

        return $out . '</div>';
    }

    private function option(string $cat, string $label, string $desc): string
    {
        $input = $cat === ''
            ? '<input type="checkbox" checked disabled>'
            : '<input type="checkbox" name="' . $cat . '" value="1" data-mc-cat>';

        return '<label class="mig-consent-option">' . $input . '<span class="mig-consent-option__text">'
            . '<span class="mig-consent-option__label">' . $this->e($label) . '</span>'
            . '<span class="mig-consent-option__desc">' . $this->e($desc) . '</span></span></label>';
    }

    /**
     * Links to the privacy policy and imprint: own URLs from the settings, else Shopware's pages from
     * Settings → Basic information (opened in Shopware's modal like in its own cookie bar).
     *
     * @param array<string, mixed> $s
     * @param array<string, string> $t
     * @param array{privacy: string, imprint: string} $pages
     *
     * @return array{html: string, privacyUrl: string}
     */
    private function links(array $s, array $t, array $pages): array
    {
        $out = [];
        $privacy = '';
        foreach (['privacy' => ['privacyUrl', 'privacyLink'], 'imprint' => ['imprintUrl', 'imprintLink']] as $kind => [$setting, $label]) {
            $url = (string) $s[$setting];
            $modal = false;
            if ($url === '' && \preg_match('/^[a-f0-9]{32}$/', $pages[$kind]) === 1) {
                // A full page where Shopware has it (6.6+: works without JavaScript), else its modal widget.
                try {
                    $url = $this->router->generate('frontend.cms.page.full', ['id' => $pages[$kind]]);
                } catch (\Throwable) {
                    try {
                        $url = $this->router->generate('frontend.cms.page', ['id' => $pages[$kind]]);
                        $modal = true;
                    } catch (\Throwable) {
                        $url = '';
                    }
                }
            }
            if ($url === '') {
                continue;
            }
            if ($kind === 'privacy') {
                $privacy = $url;
            }
            $out[] = '<a class="mig-consent-link" href="' . $this->e($url) . '"'
                . ($modal ? ' data-ajax-modal="true" data-url="' . $this->e($url) . '"' : '') . '>' . $this->e($t[$label]) . '</a>';
        }

        return ['html' => \implode(' · ', $out), 'privacyUrl' => $privacy];
    }

    private function asset(string $file): string
    {
        try {
            return $this->packages->getUrl(self::ASSET_BASE . $file, 'asset');
        } catch (\Throwable) {
            return '/' . self::ASSET_BASE . $file;
        }
    }

    private function e(string $v): string
    {
        return \htmlspecialchars($v, \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
