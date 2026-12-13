<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\License;

use Doctrine\DBAL\Connection;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Licence of „Mignuti Consent Pro“ for Shopware. Pro adds the site scan, the import from Cookiebot (admin and CLI) and
 * the CSV export of the consent log. Banner, Consent Mode, placeholders and the consent log itself are free.
 *
 * The key is checked offline – nothing is sent anywhere. Same format as the TYPO3 licences of Mignuti Media:
 * "MIGP1-<payload>.<signature>", both base64url; the payload is JSON, the signature Ed25519 over "MIGP1-<payload>".
 * Payload: v (1), id, p ("shopware-consent"), t (site | agency | customer | trial), c (customer), d (domains; empty for
 * agency), n (instances), i (issued, Y-m-d), e (expires, Y-m-d).
 *
 * Rules:
 *  - APP_ENV dev/test and shops whose hosts are all local or staging hosts (localhost, *.local, *.test, staging.* …) get
 *    Pro without a key.
 *  - A domain matches itself and its subdomains; "www." is ignored. Checked are the current request host and the hosts
 *    of all sales channel domains, so the administration may run on another domain.
 *  - After expiry the plugin keeps running as the free version; data and settings are never removed.
 *
 * Key, first one that is not empty: environment variable MIGNUTI_CONSENT_LICENSE_KEY of the server, the same variable in
 * the shop's .env/.env.local (Symfony puts these values into $_ENV/$_SERVER, not into getenv(), and never overwrites a
 * variable of the server), setting "Licence key" (global, Extensions → Mignuti Consent → Configure).
 */
final class License implements ResetInterface
{
    public const PRODUCT = 'shopware-consent';
    public const PREFIX = 'MIGP1-';
    public const ENV = 'MIGNUTI_CONSENT_LICENSE_KEY';
    public const CONFIG_KEY = 'MignutiConsent.config.licenseKey';
    /**
     * Ed25519 public key (base64) of Mignuti Media for plugin licences.
     */
    public const PUBLIC_KEY = 'CHQ6QyQ/nvCypCkeDTpkzpSJ++Cotqwbt8ppqGP2kVk=';

    public const STATUS_FREE = 'free';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_DEV = 'dev';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_TRIAL_ENDED = 'trial_ended';
    public const STATUS_DOMAIN = 'domain';
    public const STATUS_INVALID = 'invalid';
    public const STATUS_NO_SODIUM = 'no_sodium';

    private const DEV_SUFFIXES = ['localhost', 'local', 'test', 'example', 'invalid', 'ddev.site', 'lndo.site', 'docksal.site', 'docksal'];
    private const DEV_LABELS = ['staging', 'stage', 'stg', 'dev', 'develop', 'development', 'qat', 'qa', 'uat', 'test', 'testing', 'preview', 'sandbox'];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $state = null;

    public function __construct(
        private readonly SystemConfigService $config,
        private readonly Connection $db,
        private readonly RequestStack $requests,
        private readonly string $environment,
    ) {
    }

    public function reset(): void
    {
        $this->state = null;
    }

    /**
     * True when the Pro functions are available.
     */
    public function pro(): bool
    {
        return (bool) $this->state()['pro'];
    }

    /**
     * @return array{pro: bool, status: string, key: string, source: string, type: string, customer: string, domains: list<string>,
     *     instances: int, id: string, issued: string, expires: string, hosts: list<string>, matched: string, dev: bool}
     */
    public function state(): array
    {
        if ($this->state === null) {
            [$key, $source] = $this->keyWithSource();
            $this->state = self::evaluate($key, $this->hosts(), \in_array($this->environment, ['dev', 'test'], true), \date('Y-m-d'));
            $this->state['source'] = $source;
        }

        return $this->state;
    }

    /**
     * @return array{0: string, 1: string} key and its source (env | config | '')
     */
    public function keyWithSource(): array
    {
        foreach ([\getenv(self::ENV), $_ENV[self::ENV] ?? null, $_SERVER[self::ENV] ?? null] as $env) {
            if (\is_string($env) && \trim($env) !== '') {
                return [\trim($env), 'env'];
            }
        }
        try {
            $v = $this->config->get(self::CONFIG_KEY);
        } catch (\Throwable) {
            $v = null;
        }

        return \is_string($v) && \trim($v) !== '' ? [\trim($v), 'config'] : ['', ''];
    }

    /**
     * Pure evaluation (unit tested).
     *
     * @param list<string> $hosts
     *
     * @return array{pro: bool, status: string, key: string, source: string, type: string, customer: string, domains: list<string>,
     *     instances: int, id: string, issued: string, expires: string, hosts: list<string>, matched: string, dev: bool}
     */
    public static function evaluate(string $key, array $hosts, bool $devContext, string $today, ?string $publicKey = null): array
    {
        $hosts = \array_values(\array_unique(\array_filter(\array_map([self::class, 'normalizeHost'], $hosts))));
        $dev = $devContext || ($hosts !== [] && \count(\array_filter($hosts, [self::class, 'isDevHost'])) === \count($hosts));
        $out = [
            'pro' => false, 'status' => self::STATUS_FREE, 'key' => $key, 'source' => '', 'type' => '', 'customer' => '',
            'domains' => [], 'instances' => 0, 'id' => '', 'issued' => '', 'expires' => '', 'hosts' => $hosts, 'matched' => '', 'dev' => $dev,
        ];
        if ($key !== '') {
            $error = '';
            $payload = self::decode($key, $publicKey ?? self::PUBLIC_KEY, $error);
            if ($payload === null) {
                $out['status'] = $error;
            } else {
                $out['type'] = $payload['t'];
                $out['customer'] = $payload['c'];
                $out['domains'] = $payload['d'];
                $out['instances'] = $payload['n'];
                $out['id'] = $payload['id'];
                $out['issued'] = $payload['i'];
                $out['expires'] = $payload['e'];
                $matched = '';
                if ($payload['d'] === []) {
                    $matched = $payload['t'] === 'agency' ? '*' : '';
                } else {
                    foreach ($hosts as $h) {
                        foreach ($payload['d'] as $d) {
                            if (self::domainMatches($h, $d)) {
                                $matched = $h;
                                break 2;
                            }
                        }
                    }
                }
                $out['matched'] = $matched;
                $expired = $payload['e'] !== '' && $payload['e'] < $today;
                if ($matched === '') {
                    $out['status'] = self::STATUS_DOMAIN;
                } elseif (!$expired) {
                    $out['status'] = self::STATUS_ACTIVE;
                    $out['pro'] = true;
                } else {
                    $out['status'] = $payload['t'] === 'trial' ? self::STATUS_TRIAL_ENDED : self::STATUS_EXPIRED;
                }
            }
        }
        if ($dev && !$out['pro']) {
            $out['pro'] = true;
            if ($out['status'] === self::STATUS_FREE) {
                $out['status'] = self::STATUS_DEV;
            }
        }

        return $out;
    }

    /**
     * @return array{v: int, id: string, p: string, t: string, c: string, d: list<string>, n: int, i: string, e: string}|null
     */
    public static function decode(string $key, string $publicKey, string &$error = ''): ?array
    {
        $error = self::STATUS_INVALID;
        $key = \preg_replace('/\s+/', '', $key) ?? '';
        if (!\str_starts_with($key, self::PREFIX) || \substr_count($key, '.') !== 1) {
            return null;
        }
        [$body, $sig] = \explode('.', \substr($key, \strlen(self::PREFIX)), 2);
        $json = self::b64d($body);
        $signature = self::b64d($sig);
        $pk = \base64_decode($publicKey, true);
        if ($json === null || $signature === null || $pk === false) {
            return null;
        }
        if (!\function_exists('sodium_crypto_sign_verify_detached')) {
            $error = self::STATUS_NO_SODIUM;

            return null;
        }
        try {
            if (\strlen($signature) !== \SODIUM_CRYPTO_SIGN_BYTES || \strlen($pk) !== \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                || !\sodium_crypto_sign_verify_detached($signature, self::PREFIX . $body, $pk)) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }
        $p = \json_decode($json, true);
        if (!\is_array($p) || (int) ($p['v'] ?? 0) !== 1 || ($p['p'] ?? '') !== self::PRODUCT
            || !\in_array($p['t'] ?? '', ['site', 'agency', 'customer', 'trial'], true)) {
            return null;
        }
        $date = static fn (mixed $v): string => \is_string($v) && \preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : '';
        $domains = [];
        foreach ((array) ($p['d'] ?? []) as $d) {
            $d = self::normalizeHost((string) $d);
            if ($d !== '') {
                $domains[] = $d;
            }
        }
        $error = '';

        return [
            'v' => 1,
            'id' => (string) ($p['id'] ?? ''),
            'p' => self::PRODUCT,
            't' => (string) $p['t'],
            'c' => (string) ($p['c'] ?? ''),
            'd' => \array_values(\array_unique($domains)),
            'n' => \max(0, (int) ($p['n'] ?? 0)),
            'i' => $date($p['i'] ?? ''),
            'e' => $date($p['e'] ?? ''),
        ];
    }

    /**
     * Lower case, without scheme, port, path, trailing dot and leading "www.".
     */
    public static function normalizeHost(string $host): string
    {
        $host = \strtolower(\trim($host));
        if (\str_contains($host, '://')) {
            $host = (string) \parse_url($host, \PHP_URL_HOST);
        }
        $host = \preg_replace('#[/?].*$#', '', $host) ?? '';
        if (\str_starts_with($host, '[')) {
            $host = \substr($host, 1, (int) \strpos($host, ']') - 1);
        } elseif (\substr_count($host, ':') === 1) {
            $host = \explode(':', $host)[0];
        }
        $host = \rtrim($host, '.');

        return \str_starts_with($host, 'www.') ? \substr($host, 4) : $host;
    }

    /**
     * "example.org" covers "example.org" and every subdomain of it.
     */
    public static function domainMatches(string $host, string $domain): bool
    {
        $host = self::normalizeHost($host);
        $domain = self::normalizeHost($domain);

        return $domain !== '' && ($host === $domain || \str_ends_with($host, '.' . $domain));
    }

    /**
     * Local and staging hosts – Pro is free there. Private IP addresses are not (intranet shops run in production).
     */
    public static function isDevHost(string $host): bool
    {
        $host = self::normalizeHost($host);
        if ($host === '' || $host === 'localhost' || $host === '::1' || \str_starts_with($host, '127.')) {
            return true;
        }
        if (\filter_var($host, \FILTER_VALIDATE_IP) !== false) {
            return false;
        }
        foreach (self::DEV_SUFFIXES as $s) {
            if ($host === $s || \str_ends_with($host, '.' . $s)) {
                return true;
            }
        }
        $labels = \explode('.', $host);
        foreach (\array_slice($labels, 0, \max(0, \count($labels) - 2)) as $l) {
            if (\in_array($l, self::DEV_LABELS, true) || \preg_match('/^(staging|stage|dev|test|qa)[0-9-]/', $l) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string> current request host + hosts of all sales channel domains
     */
    private function hosts(): array
    {
        $hosts = [];
        $request = $this->requests->getMainRequest();
        if ($request !== null && $request->getHost() !== '') {
            $hosts[] = $request->getHost();
        }
        try {
            foreach ($this->db->fetchFirstColumn('SELECT DISTINCT url FROM sales_channel_domain') as $url) {
                $h = (string) \parse_url((string) $url, \PHP_URL_HOST);
                if ($h !== '') {
                    $hosts[] = $h;
                }
            }
        } catch (\Throwable) {
        }

        return $hosts;
    }

    private static function b64d(string $s): ?string
    {
        if ($s === '' || \preg_match('/[^A-Za-z0-9_-]/', $s) === 1) {
            return null;
        }
        $r = \base64_decode(\strtr($s, '-_', '+/') . \str_repeat('=', (4 - \strlen($s) % 4) % 4), true);

        return $r === false ? null : $r;
    }
}
