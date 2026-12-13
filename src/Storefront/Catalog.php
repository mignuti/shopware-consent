<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Storefront;

use Mignuti\Consent\Log\UnclassifiedRepository;
use Mignuti\Consent\Support\ServiceCatalog;
use Mignuti\Consent\Support\Settings;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Content of the dialog tabs "Details" and "About cookies" (same JSON format as typo3/mignuti_consent
 * ServiceCatalog::payload()): the plugin's own cookies plus every cookie of Shopware's cookie consent (its own
 * features and those other extensions register), with the name and description Shopware shows in its banner.
 * Fetched by the browser only when the dialog opens (GET /mignuti-consent/services, see ConsentController).
 * Names the admin assigned in the module (unclassified cookies) are listed as "Further cookies" in their category,
 * ignored names go to "known" – the browser check reports neither again.
 */
final class Catalog
{
    public const DECIDED_CACHE = 'mignuti_consent_unclassified_decided';
    private const LABELS = [
        'de' => [
            'intro' => 'Hier sehen Sie, welche Dienste wir je Kategorie einsetzen und welche Cookies und Speichereinträge sie verwenden.',
            'provider' => 'Anbieter',
            'purpose' => 'Zweck',
            'country' => 'Drittland',
            'dpf' => 'der Anbieter gibt an, unter dem EU-US Data Privacy Framework zertifiziert zu sein (zur Information)',
            'privacy' => 'Datenschutz',
            'privacyLink' => 'Datenschutzerklärung des Anbieters',
            'cookies' => 'Cookies und Speicher',
            'noCookies' => 'Keine Cookies oder Speichereinträge angegeben.',
            'cookieDoc' => 'Cookie-Informationen des Anbieters',
            'perProvider' => 'laut Anbieter',
            'notStated' => 'nicht angegeben',
            'none' => 'In dieser Kategorie setzen wir keine Dienste ein.',
            'types' => ['cookie' => 'Cookie', 'localStorage' => 'Local Storage', 'sessionStorage' => 'Session Storage'],
            'days' => '%d Tage',
            'session' => 'Sitzung',
            'operator' => 'Website-Betreiber',
            'flag' => 'Merkt sich, dass dieser Dienst erlaubt ist (Schalter für die Shop-Funktion).',
            'further' => 'Weitere Cookies und Speichereinträge',
            'furtherDesc' => 'Vom Shop-Betreiber dieser Kategorie zugeordnet.',
        ],
        'en' => [
            'intro' => 'This shows which services we use in each category and which cookies and storage items they use.',
            'provider' => 'Provider',
            'purpose' => 'Purpose',
            'country' => 'Third country',
            'dpf' => 'the provider states that it is certified under the EU-US Data Privacy Framework (for information)',
            'privacy' => 'Privacy',
            'privacyLink' => 'Privacy policy of the provider',
            'cookies' => 'Cookies and storage',
            'noCookies' => 'No cookies or storage items listed.',
            'cookieDoc' => 'Cookie information of the provider',
            'perProvider' => 'per provider',
            'notStated' => 'not stated',
            'none' => 'We use no services in this category.',
            'types' => ['cookie' => 'Cookie', 'localStorage' => 'Local Storage', 'sessionStorage' => 'Session Storage'],
            'days' => '%d days',
            'session' => 'session',
            'operator' => 'Website operator',
            'flag' => 'Remembers that this service is allowed (switch for the shop feature).',
            'further' => 'Further cookies and storage items',
            'furtherDesc' => 'Assigned to this category by the shop operator.',
        ],
    ];

    private const OWN = [
        'de' => [
            'n' => 'Mignuti Consent',
            'u' => 'Speichert die Cookie-Auswahl des Besuchers und eine zufällige Einwilligungs-ID als Nachweis.',
            'k' => [
                ['mignuti_consent', 'cookie', '{days}', 'Speichert Ihre Auswahl, die Version des Banners und eine zufällige Einwilligungs-ID.'],
                ['mignuti_consent_items', 'cookie', '{days}', 'Einzelne Dienste, die Sie direkt am Inhalt freigegeben haben (z. B. ein Video).'],
                ['cookie-preference', 'cookie', '{days}', 'Merkt sich für Shopware, dass Sie eine Auswahl getroffen haben.'],
            ],
        ],
        'en' => [
            'n' => 'Mignuti Consent',
            'u' => 'Stores the visitor\'s cookie choice and a random consent ID as proof of consent.',
            'k' => [
                ['mignuti_consent', 'cookie', '{days}', 'Stores your choice, the banner version and a random consent ID.'],
                ['mignuti_consent_items', 'cookie', '{days}', 'Single services you allowed directly on the content (e.g. a video).'],
                ['cookie-preference', 'cookie', '{days}', 'Tells Shopware that you have made a choice.'],
            ],
        ],
    ];

    /**
     * Browser storage of the Shopware storefront itself (not declared by its cookie consent): mini cart cache, focus
     * restore, quantity input. Listed under "Necessary" so that the check for unclassified cookies does not report them.
     */
    private const SHOP = [
        'de' => [
            'n' => 'Shopware (Shop-Funktionen)',
            'u' => 'Technisch notwendige Speichereinträge des Shops: zwischengespeicherter Warenkorb in der Kopfzeile, Wiederherstellen des Tastaturfokus, zuletzt geänderte Menge.',
            'k' => [
                ['cart-widget-template', 'localStorage', '', 'Zwischengespeicherte Warenkorb-Anzeige in der Kopfzeile.'],
                ['empty-cart-widget', 'localStorage', '', 'Merkt sich, dass der Warenkorb leer ist.'],
                ['lastQuantityChange', 'localStorage', '', 'Zuletzt geänderte Menge eines Artikels.'],
                ['sw-last-focus-*', 'sessionStorage', '', 'Stellt den Tastaturfokus nach dem Neuladen wieder her.'],
            ],
        ],
        'en' => [
            'n' => 'Shopware (shop features)',
            'u' => 'Technically necessary storage items of the shop: cached cart in the header, restoring the keyboard focus, last changed quantity.',
            'k' => [
                ['cart-widget-template', 'localStorage', '', 'Cached cart display in the header.'],
                ['empty-cart-widget', 'localStorage', '', 'Remembers that the cart is empty.'],
                ['lastQuantityChange', 'localStorage', '', 'Last changed quantity of a product.'],
                ['sw-last-focus-*', 'sessionStorage', '', 'Restores the keyboard focus after a reload.'],
            ],
        ],
    ];

    public function __construct(
        private readonly CookieMap $map,
        private readonly TranslatorInterface $translator,
        private readonly UnclassifiedRepository $unclassified,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /**
     * @param array<string, mixed> $s settings (Settings::forSalesChannel())
     * @param array<string, string> $texts resolved texts
     * @param bool $withServices false: without the services of the shared catalog (see version())
     *
     * @return array<string, mixed>
     */
    public function payload(array $s, string $lang, array $texts, bool $withServices = true): array
    {
        $l = self::LABELS[$lang];
        $days = \sprintf($l['days'], (int) $s['days']);
        $own = self::OWN[$lang];
        foreach ($own['k'] as $i => $k) {
            $own['k'][$i][2] = \str_replace('{days}', $days, $k[2]);
        }
        $shop = self::SHOP[$lang];
        foreach ($shop['k'] as $i => $k) {
            $shop['k'][$i][2] = $k[1] === 'sessionStorage' ? $l['session'] : $l['notStated'];
        }
        $byCat = ['necessary' => [
            ['n' => $own['n'], 'p' => $l['operator'], 'u' => $own['u'], 'l' => '', 'd' => '', 'x' => '', 'f' => false, 'k' => $own['k']],
            ['n' => $shop['n'], 'p' => $l['operator'], 'u' => $shop['u'], 'l' => '', 'd' => '', 'x' => '', 'f' => false, 'k' => $shop['k']],
        ],
            'preferences' => [], 'statistics' => [], 'marketing' => []];
        foreach ($this->map->cookies((string) $s['map']) as $cookie => $c) {
            if ($cookie === 'cookie-preference') {
                continue; // listed with Mignuti Consent
            }
            $name = $this->t($c['name']) ?: $cookie;
            $desc = $this->t($c['desc']);
            $exp = $c['exp'] > 0 ? \sprintf($l['days'], $c['exp']) : $l['session'];
            $byCat[$c['cat']][] = [
                'n' => self::plain($name),
                'p' => $l['operator'],
                'u' => \mb_substr(self::plain($desc !== '' ? $desc : $l['flag']), 0, 1000),
                'l' => '',
                'd' => '',
                'x' => '',
                'f' => false,
                // the guest wishlist (switched on by this cookie) keeps its products in localStorage
                'k' => $cookie === 'wishlist-enabled'
                    ? [[$cookie, 'cookie', $exp, ''], ['wishlist-*', 'localStorage', $l['notStated'], '']]
                    : [[$cookie, 'cookie', $exp, '']],
            ];
        }
        // Services the site scan / import added (setting "services", own services in "customServices").
        $services = $withServices ? ServiceCatalog::rows((string) ($s['services'] ?? ''), (string) ($s['customServices'] ?? ''), $lang, (int) $s['days']) : [];
        foreach ($services as $cat => $rows) {
            if ($rows !== []) {
                \array_push($byCat[$cat], ...$rows);
            }
        }
        $known = [];
        if (!empty($s['unclassified'])) {
            [$assigned, $known] = $this->decided();
            foreach ($assigned as $cat => $list) {
                $i = \array_search($cat, Settings::CATS, true);
                if ($i !== false && $s['cats'][$i] !== '1') {
                    // category switched off: not listed, but known (no new report)
                    \array_push($known, ...\array_column($list, 0));
                    continue;
                }
                $byCat[$cat][] = [
                    'n' => $l['further'], 'p' => $l['operator'], 'u' => $l['furtherDesc'], 'l' => '', 'd' => '', 'x' => '', 'f' => false,
                    'k' => \array_map(static fn (array $r): array => [$r[0], $r[1], $l['notStated'], ''], $list),
                ];
            }
        }
        $cats = [['id' => 'necessary', 'label' => $texts['necessaryLabel'], 'desc' => $texts['necessaryDesc'], 'services' => $byCat['necessary']]];
        foreach (Settings::CATS as $i => $cat) {
            if ($s['cats'][$i] === '1') {
                $cats[] = ['id' => $cat, 'label' => $texts[$cat . 'Label'], 'desc' => $texts[$cat . 'Desc'], 'services' => $byCat[$cat]];
            }
        }

        return ['t' => $l, 'cats' => $cats, 'about' => $texts['aboutText'], 'known' => $known];
    }

    /**
     * Clears the cached decisions (after a change in the admin module).
     */
    public function forgetDecided(): void
    {
        try {
            $this->cache->deleteItem(self::DECIDED_CACHE);
        } catch (\Throwable) {
        }
    }

    /**
     * Short content hash, part of the URL so that browsers fetch the list again after a change. Runs on every page: the
     * payload without the shared catalog (decoding it takes about 3 ms) plus what the catalog part depends on.
     *
     * @param array<string, mixed> $s settings (Settings::forSalesChannel())
     * @param array<string, string> $texts resolved texts
     */
    public function version(array $s, string $lang, array $texts): string
    {
        $json = \json_encode([
            $this->payload($s, $lang, $texts, false),
            $s['services'] ?? '',
            $s['customServices'] ?? '',
            ServiceCatalog::hash(),
        ], \JSON_UNESCAPED_UNICODE);

        return \substr(\hash('sha256', \is_string($json) ? $json : ''), 0, 12);
    }

    /**
     * Assigned names per category and ignored names (object cache, 1 hour; cleared by the admin module).
     *
     * @return array{0: array<string, list<array{0: string, 1: string}>>, 1: list<string>}
     */
    private function decided(): array
    {
        try {
            $item = $this->cache->getItem(self::DECIDED_CACHE);
            $rows = $item->isHit() ? $item->get() : null;
            if (!\is_array($rows)) {
                $rows = $this->unclassified->decided();
                $item->set($rows);
                $item->expiresAfter(3600);
                $this->cache->save($item);
            }
        } catch (\Throwable) {
            return [[], []];
        }
        $assigned = [];
        $known = [];
        foreach ($rows as $r) {
            if ((int) $r['status'] === UnclassifiedRepository::IGNORED) {
                $known[] = (string) $r['name'];
            } elseif (\in_array($r['target'], UnclassifiedRepository::TARGETS, true)) {
                $assigned[$r['target']][] = [(string) $r['name'], UnclassifiedRepository::TYPES[$r['type']] ?? 'cookie'];
            }
        }

        return [$assigned, $known];
    }

    private function t(string $key): string
    {
        if ($key === '') {
            return '';
        }
        try {
            $v = $this->translator->trans($key);
        } catch (\Throwable) {
            return '';
        }

        if ($v !== $key) {
            return $v;
        }

        // 6.7.3+: the core cookie service delivers names already translated – keep them; an untranslated
        // snippet key ("cookie.groupX") stays empty
        return \preg_match('/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+)+$/', $key) === 1 ? '' : $key;
    }

    private static function plain(string $v): string
    {
        return \trim((string) \preg_replace('/\s+/u', ' ', \html_entity_decode(\strip_tags($v), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
    }
}
