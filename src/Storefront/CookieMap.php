<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Storefront;

use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Bridge to Shopware's own cookie consent (CookieProviderInterface): every cookie of its groups belongs to one
 * Mignuti category. The visitor decides per category in the Mignuti banner; shopware-bridge.js then sets or removes
 * these cookies (with the value and lifetime Shopware declares), sets "cookie-preference" and publishes the event
 * "CookieConfiguration_Update" – exactly what Shopware's own banner does. Shopware features and other extensions that
 * check their cookie (Google Analytics: google-analytics-enabled, CMS videos: youtube-video / vimeo-video, wishlist)
 * keep working.
 *
 * Category of a cookie: manual line "cookie:category" (setting "map") → known cookie → group → marketing.
 *
 * Source of the groups: from 6.7.3 the core service Shopware\Core\Content\Cookie\Service\CookieProvider (it also
 * collects what extensions add with CookieGroupCollectEvent, apps and app scripts – the storefront banner uses it);
 * before that, and outside a storefront request, the deprecated CookieProviderInterface.
 */
final class CookieMap
{
    public const CATEGORIES = ['necessary', 'preferences', 'statistics', 'marketing'];

    /**
     * Cookies Shopware itself declares; YouTube/Vimeo sit in Shopware's comfort group but transfer data to Google/Vimeo.
     */
    private const KNOWN = [
        'google-analytics-enabled' => 'statistics',
        'google-ads-enabled' => 'marketing',
        'youtube-video' => 'marketing',
        'vimeo-video' => 'marketing',
        'wishlist-enabled' => 'preferences',
    ];

    private const GROUPS = [
        'cookie.groupRequired' => 'necessary',
        'cookie.groupComfortFeatures' => 'preferences',
        'cookie.groupStatistical' => 'statistics',
        'cookie.groupMarketing' => 'marketing',
    ];

    /**
     * $provider: legacy interface for 6.5–6.7.2 (the replacement CookieGroupCollectEvent does not exist in 6.5/6.6);
     * $coreProvider: Shopware\Core\Content\Cookie\Service\CookieProvider (6.7.3+), typed loosely so that the class
     * need not exist.
     */
    public function __construct(
        private readonly ?CookieProviderInterface $provider, // @phpstan-ignore parameter.deprecatedInterface
        private readonly ?object $coreProvider = null,
        private readonly ?RequestStack $requests = null,
    ) {
    }

    /**
     * Every cookie of Shopware's banner: [cookie name => [category, value, expiration days, label snippet, description snippet, group snippet]].
     *
     * @return array<string, array{cat: string, value: string, exp: int, name: string, desc: string, group: string}>
     */
    public function cookies(string $mapSetting): array
    {
        $manual = self::parse($mapSetting);
        $out = [];
        try {
            $groups = $this->coreGroups() ?? $this->provider?->getCookieGroups() ?? []; // @phpstan-ignore method.deprecatedInterface
        } catch (\Throwable) {
            return [];
        }
        foreach ($groups as $group) {
            $group = self::arr($group);
            if ($group === null) {
                continue;
            }
            $groupName = (string) ($group['snippet_name'] ?? '');
            $entries = isset($group['entries']) && \is_iterable($group['entries']) ? $group['entries'] : [$group];
            foreach ($entries as $entry) {
                $entry = self::arr($entry);
                if ($entry === null) {
                    continue;
                }
                $cookie = (string) ($entry['cookie'] ?? '');
                if ($cookie === '' || \preg_match('/^[\w.-]{1,100}$/', $cookie) !== 1) {
                    continue;
                }
                $cat = $manual[$cookie] ?? self::KNOWN[$cookie] ?? self::GROUPS[$groupName] ?? 'marketing';
                $out[$cookie] = [
                    'cat' => $cat,
                    'value' => \mb_substr((string) ($entry['value'] ?? '1'), 0, 100) ?: '1',
                    'exp' => \max(0, \min(730, (int) ($entry['expiration'] ?? 30))),
                    'name' => (string) ($entry['snippet_name'] ?? ''),
                    'desc' => (string) ($entry['snippet_description'] ?? ''),
                    'group' => $groupName,
                ];
            }
        }

        return $out;
    }

    /**
     * Lines "cookie:category" (also "cookie=category"); unknown categories are ignored.
     *
     * @return array<string, string>
     */
    public static function parse(string $setting): array
    {
        $out = [];
        foreach (\preg_split('/[\r\n,;]+/', $setting) ?: [] as $line) {
            $parts = \preg_split('/\s*[:=]\s*/', \trim($line), 2);
            if (!\is_array($parts) || \count($parts) !== 2) {
                continue;
            }
            $id = \trim($parts[0]);
            $cat = \strtolower(\trim($parts[1]));
            if ($id !== '' && \preg_match('/^[\w.-]{1,100}$/', $id) === 1 && \in_array($cat, self::CATEGORIES, true)) {
                $out[$id] = $cat;
            }
        }

        return $out;
    }

    /**
     * Category of an embed kind (youtube, vimeo, maps) – follows the mapping of Shopware's video cookies.
     */
    public static function embedCategory(string $kind, array $cookies): string
    {
        $cookie = ['youtube' => 'youtube-video', 'vimeo' => 'vimeo-video'][$kind] ?? '';

        return $cookie !== '' && isset($cookies[$cookie]) ? $cookies[$cookie]['cat'] : 'marketing';
    }

    /**
     * Groups of the 6.7.3+ core cookie provider as the arrays of the old interface; null when it is not available
     * (6.5–6.7.2) or there is no storefront request with a sales channel context (then the legacy provider answers).
     *
     * @return list<array<string, mixed>>|null
     */
    private function coreGroups(): ?array
    {
        $request = $this->requests?->getMainRequest();
        if ($this->coreProvider === null || $request === null || !\method_exists($this->coreProvider, 'getCookieGroups')) {
            return null;
        }
        $context = $request->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_CONTEXT_OBJECT);
        if (!$context instanceof SalesChannelContext) {
            return null;
        }
        $out = [];
        foreach ($this->coreProvider->getCookieGroups($request, $context) as $group) {
            if (!\is_object($group) || !\method_exists($group, 'getTechnicalName')) {
                continue;
            }
            $row = ['snippet_name' => (string) $group->getTechnicalName(), 'entries' => []];
            $cookie = \method_exists($group, 'getCookie') ? $group->getCookie() : null;
            if (\is_string($cookie) && $cookie !== '') {
                // a group that is a cookie itself
                $row['entries'][] = [
                    'cookie' => $cookie,
                    'value' => isset($group->value) ? (string) $group->value : '1',
                    'expiration' => isset($group->expiration) ? (int) $group->expiration : 30,
                    'snippet_name' => isset($group->name) ? (string) $group->name : '',
                    'snippet_description' => isset($group->description) ? (string) $group->description : '',
                ];
            }
            foreach ((\method_exists($group, 'getEntries') ? $group->getEntries() : null) ?? [] as $e) {
                if (!\is_object($e) || !isset($e->cookie)) {
                    continue;
                }
                $row['entries'][] = [
                    'cookie' => (string) $e->cookie,
                    'value' => isset($e->value) ? (string) $e->value : '1',
                    'expiration' => isset($e->expiration) ? (int) $e->expiration : 30,
                    'snippet_name' => isset($e->name) ? (string) $e->name : '',
                    'snippet_description' => isset($e->description) ? (string) $e->description : '',
                ];
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * Groups/entries are arrays in 6.5–6.7; accept array-like objects too.
     */
    private static function arr(mixed $v): ?array
    {
        if (\is_array($v)) {
            return $v;
        }
        if (\is_object($v) && \method_exists($v, 'jsonSerialize')) {
            $j = $v->jsonSerialize();

            return \is_array($j) ? self::snake($j) : null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $a
     */
    private static function snake(array $a): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            $out[\strtolower((string) \preg_replace('/(?<!^)[A-Z]/', '_$0', (string) $k))] = $v;
        }

        return $out;
    }
}
