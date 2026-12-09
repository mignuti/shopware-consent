<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Controller;

use Mignuti\Consent\Import\Importer;
use Mignuti\Consent\License\License;
use Mignuti\Consent\Scan\Scanner;
use Mignuti\Consent\Support\ServiceCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Admin API for the site scan and the import (module "Mignuti Consent" → "Website-Prüfung & Import"):
 *  - GET  /api/_action/mignuti-consent/scan?salesChannelId=        channels, state, suggestions, other hosts
 *  - POST /api/_action/mignuti-consent/scan  {salesChannelId, do: start|step|apply, keys, cats}
 *  - GET  /api/_action/mignuti-consent/import                       other consent extensions (hint only)
 *  - POST /api/_action/mignuti-consent/import {salesChannelId, do: cookiebot|apply, cbid, referer, pick}
 *  - GET  /api/_action/mignuti-consent/license                     licence state (Free/Pro) for the module
 * Scan and import are Pro functions: without Pro the POST routes answer 403 {error: pro}; the GET routes still answer
 * (state with pro: false) so the module can show what Pro adds.
 * Only for admin users with the privilege to change the system configuration.
 */
final class AdminToolsController
{
    public function __construct(
        private readonly Scanner $scanner,
        private readonly Importer $importer,
        private readonly License $license,
    ) {
    }

    #[Route(path: '/api/_action/mignuti-consent/scan', name: 'api.action.mignuti-consent.scan', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['GET'])]
    public function scanState(Request $request): JsonResponse
    {
        $channels = $this->scanner->channels();
        $channel = $this->channel((string) $request->query->get('salesChannelId', ''), $channels);

        return $this->state($channel, $channels);
    }

    #[Route(path: '/api/_action/mignuti-consent/scan', name: 'api.action.mignuti-consent.scan.do', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['POST'])]
    public function scanDo(Request $request): JsonResponse
    {
        if (!$this->license->pro()) {
            return self::needsPro();
        }
        $channels = $this->scanner->channels();
        $channel = $this->channel((string) $request->request->get('salesChannelId', ''), $channels);
        if ($channel === '') {
            return new JsonResponse(['error' => 'channel'], 400);
        }
        $do = (string) $request->request->get('do', '');
        if ($do === 'start') {
            $this->scanner->start($channel);
            $this->scanner->step($channel, 6.0);
        } elseif ($do === 'step') {
            $this->scanner->step($channel, 8.0);
        } elseif ($do === 'apply') {
            $keys = \array_values(\array_filter(\array_map('strval', (array) $request->request->all('keys')), static fn (string $k): bool => \preg_match('/^[a-z0-9_]{1,60}$/', $k) === 1));
            $cats = [];
            foreach ((array) $request->request->all('cats') as $k => $c) {
                if (\is_string($k) && \in_array($c, ServiceCatalog::CATEGORIES, true)) {
                    $cats[$k] = (string) $c;
                }
            }
            $this->scanner->apply($channel, $keys, $cats);
        } else {
            return new JsonResponse(['error' => 'do'], 400);
        }

        return $this->state($channel, $channels);
    }

    #[Route(path: '/api/_action/mignuti-consent/import', name: 'api.action.mignuti-consent.import', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['GET'])]
    public function importInfo(): JsonResponse
    {
        return new JsonResponse(['others' => $this->importer->otherConsentPlugins()], 200, ['Cache-Control' => 'no-store']);
    }

    #[Route(path: '/api/_action/mignuti-consent/import', name: 'api.action.mignuti-consent.import.do', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['POST'])]
    public function importDo(Request $request): JsonResponse
    {
        if (!$this->license->pro()) {
            return self::needsPro();
        }
        $channels = $this->scanner->channels();
        $channel = $this->channel((string) $request->request->get('salesChannelId', ''), $channels);
        if ($channel === '') {
            return new JsonResponse(['error' => 'channel'], 400);
        }
        $do = (string) $request->request->get('do', '');
        if ($do === 'cookiebot') {
            $referer = (string) $request->request->get('referer', '');
            if ($referer === '') {
                foreach ($channels as $c) {
                    if ($c['id'] === $channel) {
                        $referer = $c['domains'][0];
                    }
                }
            }
            try {
                $js = $this->importer->fetchCookiebot(\trim((string) $request->request->get('cbid', '')), $referer);
            } catch (\InvalidArgumentException $e) {
                return new JsonResponse(['error' => $e->getMessage()], 400);
            } catch (\Throwable) {
                return new JsonResponse(['error' => 'fetch'], 502);
            }
            $services = Importer::parseCookiebot($js);
            if ($services === []) {
                return new JsonResponse(['error' => 'empty'], 422);
            }

            return new JsonResponse($this->importer->preview($channel, 'cookiebot', $services), 200, ['Cache-Control' => 'no-store']);
        }
        if ($do === 'apply') {
            $pick = \array_values(\array_map('intval', (array) $request->request->all('pick')));

            return new JsonResponse($this->importer->apply($channel, $pick, $this->scanner) + ['services' => $this->scanner->configured($channel)]);
        }

        return new JsonResponse(['error' => 'do'], 400);
    }

    #[Route(path: '/api/_action/mignuti-consent/license', name: 'api.action.mignuti-consent.license', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['GET'])]
    public function license(): JsonResponse
    {
        $s = $this->license->state();
        unset($s['key']); // never echo the key back

        return new JsonResponse($s, 200, ['Cache-Control' => 'no-store']);
    }

    private static function needsPro(): JsonResponse
    {
        return new JsonResponse(['error' => 'pro'], 403, ['Cache-Control' => 'no-store']);
    }

    /**
     * @param list<array{id: string, name: string, domains: list<string>}> $channels
     */
    private function channel(string $id, array $channels): string
    {
        $id = \strtolower($id);
        foreach ($channels as $c) {
            if ($c['id'] === $id) {
                return $id;
            }
        }

        return $id === '' && $channels !== [] ? $channels[0]['id'] : '';
    }

    /**
     * @param list<array{id: string, name: string, domains: list<string>}> $channels
     */
    private function state(string $channel, array $channels): JsonResponse
    {
        $state = $channel !== '' ? $this->scanner->state($channel) : ['status' => 'none'];
        $hosts = [];
        foreach ((array) ($state['hosts'] ?? []) as $host => $h) {
            $hosts[] = ['host' => (string) $host, 'label' => (string) $h['label'], 'count' => (int) $h['count'], 'firstPage' => (string) ($h['pages'][0] ?? '')];
        }

        return new JsonResponse([
            'channels' => $channels,
            'channel' => $channel,
            'status' => (string) ($state['status'] ?? 'none'),
            'total' => \count((array) ($state['urls'] ?? [])),
            'pos' => (int) ($state['pos'] ?? 0),
            'scanned' => (int) ($state['scanned'] ?? 0),
            'found' => Scanner::foundCount($state),
            'maxPages' => $this->scanner->maxPages($channel),
            'failed' => (int) ($state['failed'] ?? 0),
            'failedUrls' => (array) ($state['failedUrls'] ?? []),
            'finished' => (int) ($state['finished'] ?? 0),
            'error' => (string) ($state['error'] ?? ''),
            'suggestions' => $channel !== '' ? $this->scanner->suggestions($channel) : [],
            'hosts' => $hosts,
            'services' => $channel !== '' ? $this->scanner->configured($channel) : '',
            'pro' => $this->license->pro(),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
