<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Support;

use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Validated plugin settings (Resources/config/config.xml, key MignutiConsent.config.*) per sales channel.
 * Values set on the command line arrive as strings ("false", "0") – read as false, not as a non-empty string.
 */
final class Settings implements ResetInterface
{
    public const PREFIX = 'MignutiConsent.config.';
    public const CATS = ['preferences', 'statistics', 'marketing'];

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $cache = [];

    public function __construct(private readonly SystemConfigService $config)
    {
    }

    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * @return array<string, mixed>
     */
    public function forSalesChannel(?string $salesChannelId): array
    {
        $key = $salesChannelId ?? '';
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $get = function (string $k) use ($salesChannelId): mixed {
            try {
                return $this->config->get(self::PREFIX . $k, $salesChannelId);
            } catch (\Throwable) {
                return null;
            }
        };
        $yes = static function (mixed $v, bool $def = true): bool {
            if ($v === null || $v === '') {
                return $def;
            }
            if (\is_bool($v)) {
                return $v;
            }

            return !\in_array(\strtolower(\trim((string) $v)), ['0', 'false', 'no', 'off', 'n'], true);
        };
        $int = static function (mixed $v, int $def, int $min, int $max): int {
            return \is_numeric($v) ? \max($min, \min($max, (int) $v)) : $def;
        };
        $enum = static function (mixed $v, array $allowed): string {
            $v = \is_string($v) ? \trim($v) : '';

            return \in_array($v, $allowed, true) ? $v : $allowed[0];
        };
        $str = static fn (mixed $v): string => \is_scalar($v) ? \trim((string) $v) : '';

        $version = $str($get('version'));
        if (\preg_match('/^[A-Za-z0-9_-]{1,20}$/', $version) !== 1) {
            $version = '1';
        }

        return $this->cache[$key] = [
            'active' => $yes($get('active')),
            'cats' => ($yes($get('catPreferences')) ? '1' : '0') . ($yes($get('catStatistics')) ? '1' : '0')
                . ($yes($get('catMarketing')) ? '1' : '0'),
            'map' => $str($get('map')),
            'consentMode' => $yes($get('consentMode')),
            'embeds' => $yes($get('embeds')),
            'fab' => $yes($get('fab')),
            'compat' => $yes($get('cookiebot'), false),
            'accent' => Ci::hex($str($get('accent')) ?: '#0f6b5c'),
            'scheme' => $enum($get('scheme'), Ci::SCHEMES),
            'layout' => $enum($get('layout'), Ci::LAYOUTS),
            'radius' => $enum($get('radius'), ['soft', 'sharp', 'round']),
            'version' => $version,
            'days' => $int($get('days'), 365, 1, 730),
            'log' => $yes($get('log')),
            'logDays' => $int($get('logDays'), 1095, 0, 36500),
            'privacyUrl' => self::url($str($get('privacyUrl'))),
            'imprintUrl' => self::url($str($get('imprintUrl'))),
            'unclassified' => $yes($get('unclassified')),
            'legalNoBanner' => $yes($get('legalNoBanner')),
            'services' => \mb_substr($str($get('services')), 0, 5000),
            'customServices' => \mb_substr($str($get('customServices')), 0, 60000),
        ];
    }

    /**
     * Absolute http(s) URL or a path on the own shop; anything else is dropped.
     */
    public static function url(string $url): string
    {
        return \preg_match('#^(https?://[^\s"<>]+|/[^\s"<>]*)$#i', $url) === 1 ? \mb_substr($url, 0, 500) : '';
    }
}
