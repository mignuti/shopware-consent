<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Controller;

use Mignuti\Consent\Log\LogRepository;
use Mignuti\Consent\Log\UnclassifiedRepository;
use Mignuti\Consent\Storefront\Catalog;
use Mignuti\Consent\Storefront\Renderer;
use Mignuti\Consent\Support\Settings;
use Mignuti\Consent\Support\StateStore;
use Psr\Log\LoggerInterface;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route; // 6.5 (Symfony 6.x) has no Attribute\Route; still present in 6.7

/**
 * Three small storefront routes:
 *  - POST /mignuti-consent/log      one consent decision (JSON as text/plain, sent with fetch keepalive),
 *  - POST /mignuti-consent/unclassified names of cookies/storage keys no service declares (at most 40 per request,
 *    10 requests per hour and client; names only, see UnclassifiedRepository),
 *  - GET  /mignuti-consent/services content of the dialog tabs "Details" / "About cookies" (cacheable JSON).
 * The log accepts only small same-origin bodies, validates every field and is rate limited (120 per hour and client;
 * client = IPv4 address or IPv6 /64 network; the counter key is an HMAC of client + hour in the state table – the IP is
 * never stored). Rejected decisions (429) are counted per day and shown in the admin module. No CSRF token and no
 * session: the page with the banner may come from Shopware's HTTP cache.
 *
 * Consent cookie from the server (1.2.1, Safari): Safari caps cookies written by JavaScript to 7 days. The decision
 * carries the exact cookie value of the script ("ck") and its lifetime in days ("ld"); if it equals the logged decision
 * and the current banner version, the accepted answer sets the same cookie again as an HTTP cookie (see cookie()).
 */
final class ConsentController
{
    private const MAX_BODY = 2048;
    private const LIMIT_PER_HOUR = 120;
    private const COOKIE = 'mignuti_consent';
    private const COOKIE_PATTERN = '/^([A-Za-z0-9_-]{1,20})\|([a-f0-9]{32})\|([01]{3})\|([0-9a-z]{1,12})$/D';
    private const UNCLASSIFIED_PER_HOUR = 10;
    private const MAX_NAMES = 40;

    public function __construct(
        private readonly Settings $settings,
        private readonly LogRepository $log,
        private readonly UnclassifiedRepository $unclassified,
        private readonly Renderer $renderer,
        private readonly Catalog $catalog,
        private readonly StateStore $store,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route(path: '/mignuti-consent/log', name: 'frontend.mignuti-consent.log', defaults: ['_routeScope' => ['storefront'], 'XmlHttpRequest' => true, 'csrf_protected' => false, '_httpCache' => false], methods: ['POST'])]
    public function log(Request $request): Response
    {
        if (!self::sameOrigin($request)) {
            return $this->status(403);
        }
        $body = (string) $request->getContent();
        if ($body === '' || \strlen($body) > self::MAX_BODY) {
            return $this->status(400);
        }
        $data = \json_decode($body, true);
        $row = \is_array($data) ? self::validate($data) : null;
        if ($row === null) {
            return $this->status(400);
        }
        $channel = (string) $request->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID, '');
        $s = $this->settings->forSalesChannel($channel !== '' ? $channel : null);
        if (!$s['active']) {
            return $this->status(204);
        }
        $cookie = self::cookie($data, $row, $s, $request);
        if (!$s['log']) {
            return $this->withCookie($this->status(204), $cookie);
        }
        if (!$this->allow($request, 'mig_cs_rl_', self::LIMIT_PER_HOUR)) {
            $this->store->hit(self::droppedKey(\time()), 8 * 86400);

            return $this->status(429);
        }
        $row = ['sales_channel' => \preg_match('/^[a-f0-9]{32}$/', $channel) === 1 ? $channel : ''] + $row;
        try {
            $this->log->add($row);
            if (\random_int(1, 50) === 1) {
                $this->log->purge(fn (string $id): int => (int) $this->settings->forSalesChannel($id !== '' ? $id : null)['logDays']);
            }
        } catch (\Throwable $e) {
            $this->logger->warning('mignuti_consent: log write failed: ' . $e->getMessage());

            return $this->status(503);
        }

        return $this->withCookie($this->status(204), $cookie);
    }

    #[Route(path: '/mignuti-consent/unclassified', name: 'frontend.mignuti-consent.unclassified', defaults: ['_routeScope' => ['storefront'], 'XmlHttpRequest' => true, 'csrf_protected' => false, '_httpCache' => false], methods: ['POST'])]
    public function unclassified(Request $request): Response
    {
        if (!self::sameOrigin($request)) {
            return $this->status(403);
        }
        $body = (string) $request->getContent();
        if ($body === '' || \strlen($body) > 8192) {
            return $this->status(400);
        }
        $names = self::names(\json_decode($body, true));
        if ($names === null) {
            return $this->status(400);
        }
        $channel = (string) $request->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID, '');
        $s = $this->settings->forSalesChannel($channel !== '' ? $channel : null);
        if (!$s['active'] || !$s['unclassified']) {
            return $this->status(204);
        }
        if (!$this->allow($request, 'mig_cs_ru_', self::UNCLASSIFIED_PER_HOUR)) {
            return $this->status(429);
        }
        try {
            $this->unclassified->report($names);
        } catch (\Throwable $e) {
            $this->logger->warning('mignuti_consent: unclassified write failed: ' . $e->getMessage());

            return $this->status(503);
        }

        return $this->status(204);
    }

    /**
     * Body {"n": [[name, "c"|"l"|"s"], …]} → validated, unique list; null if anything is invalid.
     *
     * @return list<array{0: string, 1: string}>|null
     */
    public static function names(mixed $data): ?array
    {
        if (!\is_array($data) || !\is_array($data['n'] ?? null) || $data['n'] === [] || \count($data['n']) > self::MAX_NAMES) {
            return null;
        }
        $names = [];
        foreach ($data['n'] as $row) {
            if (!\is_array($row) || \count($row) !== 2 || !\is_string($row[0] ?? null)
                || !\is_string($row[1] ?? null) || !isset(UnclassifiedRepository::TYPES[$row[1]])) {
                return null;
            }
            $name = UnclassifiedRepository::cookieName($row[0]);
            if ($name === '' || $name !== $row[0]) {
                return null;
            }
            $names[$row[1] . $name] = [$name, $row[1]];
        }

        return \array_values($names);
    }

    #[Route(path: '/mignuti-consent/services', name: 'frontend.mignuti-consent.services', defaults: ['_routeScope' => ['storefront'], 'XmlHttpRequest' => true, '_httpCache' => false], methods: ['GET'])]
    public function services(Request $request): Response
    {
        $channel = (string) $request->attributes->get(PlatformRequest::ATTRIBUTE_SALES_CHANNEL_ID, '');
        $s = $this->settings->forSalesChannel($channel !== '' ? $channel : null);
        $lang = $request->query->get('l') === 'de' ? 'de' : 'en';
        $payload = $this->catalog->payload($s, $lang, $this->renderer->texts($lang));

        return new JsonResponse($payload, 200, [
            // The URL carries a content hash (?h=…): safe to cache; private because it depends on the language.
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * @param array<mixed> $d
     *
     * @return array{consent_id: string, config_version: string, preferences: int, statistics: int, marketing: int, action: string, language: string, page: string}|null
     */
    public static function validate(array $d): ?array
    {
        $id = (string) ($d['id'] ?? '');
        $v = (string) ($d['v'] ?? '');
        $c = (string) ($d['c'] ?? '');
        $a = (string) ($d['a'] ?? '');
        if (\preg_match('/^[a-f0-9]{32}$/', $id) !== 1 || \preg_match('/^[A-Za-z0-9_-]{1,20}$/', $v) !== 1
            || \preg_match('/^[01]{3}$/', $c) !== 1 || !\in_array($a, LogRepository::ACTIONS, true)) {
            return null;
        }
        $lang = (string) ($d['lang'] ?? '');
        $page = (string) \parse_url((string) ($d['p'] ?? ''), \PHP_URL_PATH);

        return [
            'consent_id' => $id,
            'config_version' => $v,
            'preferences' => (int) $c[0],
            'statistics' => (int) $c[1],
            'marketing' => (int) $c[2],
            'action' => $a,
            'language' => \preg_match('/^[a-z]{2}$/', $lang) === 1 ? $lang : '',
            'page' => \mb_substr((string) \preg_replace('/[^\x20-\x7E\x{A0}-\x{FFFF}]/u', '', $page), 0, 255),
        ];
    }

    /**
     * Decisions not logged because of the rate limit, in the last $days days including today (admin module).
     */
    public static function dropped(StateStore $store, int $days = 7): int
    {
        $n = 0;
        for ($i = 0; $i < $days; ++$i) {
            $n += (int) $store->get(self::droppedKey(\time() - $i * 86400));
        }

        return $n;
    }

    /**
     * Client for the rate limit: IPv4 address as is, IPv6 summarised to the /64 network (one connection usually gets a
     * whole /64 and can change the rest at will). IPv4-mapped IPv6 addresses count as IPv4.
     */
    public static function client(string $ip): string
    {
        $bin = \str_contains($ip, ':') ? @\inet_pton($ip) : false;
        if (!\is_string($bin) || \strlen($bin) !== 16) {
            return $ip;
        }
        if (\str_starts_with($bin, \str_repeat("\0", 10) . "\xff\xff")) {
            return (string) \inet_ntop(\substr($bin, 12));
        }

        return \bin2hex(\substr($bin, 0, 8)) . '::/64';
    }

    /**
     * The consent cookie as the script wrote it, or null if the request carries no valid value (or came over http). It must equal the
     * logged decision (version, ID, bits) and the current banner version. Written raw like the script does ("|" is
     * allowed in a cookie value, RFC 6265); no HttpOnly – the script reads it.
     *
     * @param array<mixed> $d
     * @param array{consent_id: string, config_version: string, preferences: int, statistics: int, marketing: int, action: string, language: string, page: string} $row
     * @param array<string, mixed> $s settings
     */
    private static function cookie(array $d, array $row, array $s, Request $request): ?Cookie
    {
        $value = \is_string($d['ck'] ?? null) ? $d['ck'] : '';
        if (\preg_match(self::COOKIE_PATTERN, $value, $m) !== 1
            || $m[1] !== $row['config_version'] || $m[1] !== $s['version'] || $m[2] !== $row['consent_id']
            || $m[3] !== $row['preferences'] . $row['statistics'] . $row['marketing']) {
            return null;
        }
        // Always "Secure" (Store rule), so only for pages on https – an http page keeps the script's own cookie. Behind a
        // proxy Shopware does not trust, isSecure() is false although the shop runs on https: the Origin tells.
        if (!$request->isSecure() && !\str_starts_with(\strtolower((string) $request->headers->get('Origin', '')), 'https://')) {
            return null;
        }
        $days = \max(1, \min(730, \is_numeric($d['ld'] ?? null) ? (int) $d['ld'] : (int) $s['days']));

        return new Cookie(self::COOKIE, $value, \time() + $days * 86400, '/', null, true, false, true, Cookie::SAMESITE_LAX);
    }

    private static function droppedKey(int $time): string
    {
        return 'mig_cs_dropped_' . \gmdate('Ymd', $time);
    }

    /**
     * Beacons of the own pages only (Sec-Fetch-Site / Origin).
     */
    private static function sameOrigin(Request $request): bool
    {
        $fetchSite = (string) $request->headers->get('Sec-Fetch-Site', '');
        $origin = (string) $request->headers->get('Origin', '');

        return !(($fetchSite !== '' && $fetchSite !== 'same-origin')
            || ($origin !== '' && \parse_url($origin, \PHP_URL_HOST) !== $request->getHost()));
    }

    private function allow(Request $request, string $prefix, int $limit): bool
    {
        // Counter in the plugin's state table (not the object cache: that is not shared across requests everywhere).
        $key = $prefix . \substr(\hash_hmac('sha256', self::client((string) $request->getClientIp()) . '|' . \gmdate('YmdH'), $this->log->anchor()), 0, 32);

        // 0 = table not reachable: do not block logging.
        return $this->store->hit($key, 3600) <= $limit;
    }

    private function withCookie(Response $response, ?Cookie $cookie): Response
    {
        if ($cookie !== null) {
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    private function status(int $code): Response
    {
        if ($code === Response::HTTP_NO_CONTENT) {
            return new Response(null, Response::HTTP_NO_CONTENT, ['Cache-Control' => 'no-store']);
        }

        return new Response(Response::$statusTexts[$code] ?? 'Error', $code, ['Cache-Control' => 'no-store', 'Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
