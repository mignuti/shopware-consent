<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Controller;

use Mignuti\Consent\License\License;
use Mignuti\Consent\Log\LogRepository;
use Mignuti\Consent\Log\UnclassifiedRepository;
use Mignuti\Consent\Storefront\Catalog;
use Mignuti\Consent\Support\StateStore;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Admin API for the consent log (module "Mignuti Consent" in Settings → Extensions):
 *  - GET /api/_action/mignuti-consent/log?since=&action=&id=&page=   list (50 per page), statistics, chain check
 *  - GET /api/_action/mignuti-consent/log/csv?since=&action=&id=     CSV export (UTF-8 with BOM, semicolon) – Pro
 *  - GET/POST /api/_action/mignuti-consent/unclassified             unclassified cookies: list / assign, ignore, delete
 * Only for admin users with the privilege to change the system configuration.
 */
final class AdminLogController
{
    private const PER_PAGE = 50;

    public function __construct(
        private readonly LogRepository $log,
        private readonly UnclassifiedRepository $unclassified,
        private readonly Catalog $catalog,
        private readonly License $license,
        private readonly StateStore $store,
    ) {
    }

    #[Route(path: '/api/_action/mignuti-consent/log', name: 'api.action.mignuti-consent.log', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $filter = self::filter($request);
        $page = \max(1, (int) $request->query->get('page', 1));
        $out = [
            'total' => $this->log->count($filter),
            'page' => $page,
            'limit' => self::PER_PAGE,
            'rows' => $this->log->search($filter, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'stats' => [
                'd30' => $this->log->stats(\time() - 30 * 86400),
                'all' => $this->log->stats(0),
            ],
            'dropped' => ConsentController::dropped($this->store),
        ];
        if ($request->query->getBoolean('verify')) {
            $out['chain'] = $this->log->verifyChain();
        }

        return new JsonResponse($out, 200, ['Cache-Control' => 'no-store']);
    }

    #[Route(path: '/api/_action/mignuti-consent/log/csv', name: 'api.action.mignuti-consent.log.csv', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['GET'])]
    public function csv(Request $request): Response
    {
        if (!$this->license->pro()) {
            return new JsonResponse(['error' => 'pro'], 403, ['Cache-Control' => 'no-store']);
        }
        $filter = self::filter($request);
        $log = $this->log;
        $total = $log->count($filter);
        $res = new StreamedResponse(static function () use ($log, $filter): void {
            if (\function_exists('set_time_limit')) {
                @\set_time_limit(600);
            }
            echo "\xEF\xBB\xBF" . self::csvLine(['id', 'date_utc', 'sales_channel', 'consent_id', 'config_version', 'preferences', 'statistics', 'marketing', 'action', 'language', 'page', 'prev_hash', 'entry_hash']);
            $log->each($filter, static function (array $r): void {
                echo self::csvLine([
                    $r['id'], \gmdate('Y-m-d H:i:s', (int) $r['crdate']), $r['sales_channel'], $r['consent_id'], $r['config_version'],
                    $r['preferences'], $r['statistics'], $r['marketing'], $r['action'], $r['language'], self::csvSafe((string) $r['page']),
                    $r['prev_hash'], $r['entry_hash'],
                ]);
            });
        });
        $res->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $res->headers->set('Content-Disposition', 'attachment; filename="' . self::csvName($total) . '"');
        $res->headers->set('Cache-Control', 'no-store');

        return $res;
    }

    #[Route(path: '/api/_action/mignuti-consent/unclassified', name: 'api.action.mignuti-consent.unclassified', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['GET'])]
    public function unclassifiedList(): JsonResponse
    {
        $rows = \array_map(static fn (array $r): array => [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'type' => UnclassifiedRepository::TYPES[$r['type']] ?? 'cookie',
            'first_seen' => (int) $r['first_seen'], 'last_seen' => (int) $r['last_seen'], 'hits' => (int) $r['hits'],
            'status' => (int) $r['status'], 'target' => (string) $r['target'],
        ], $this->unclassified->list());

        return new JsonResponse(['rows' => $rows, 'new' => $this->unclassified->countNew()], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * Body {"id": 1, "do": "assign"|"ignore"|"reset"|"delete", "target": "necessary"|"preferences"|"statistics"|"marketing"}.
     */
    #[Route(path: '/api/_action/mignuti-consent/unclassified', name: 'api.action.mignuti-consent.unclassified.update', defaults: ['_routeScope' => ['api'], '_acl' => ['system.system_config']], methods: ['POST'])]
    public function unclassifiedUpdate(Request $request): JsonResponse
    {
        $data = \json_decode((string) $request->getContent(), true);
        $id = \is_array($data) ? (int) ($data['id'] ?? 0) : 0;
        $do = \is_array($data) ? (string) ($data['do'] ?? '') : '';
        $target = \is_array($data) ? (string) ($data['target'] ?? '') : '';
        if ($id < 1 || !\in_array($do, ['assign', 'ignore', 'reset', 'delete'], true)
            || ($do === 'assign' && !\in_array($target, UnclassifiedRepository::TARGETS, true))) {
            return new JsonResponse(['ok' => false], 400);
        }
        match ($do) {
            'assign' => $this->unclassified->setStatus($id, UnclassifiedRepository::ASSIGNED, $target),
            'ignore' => $this->unclassified->setStatus($id, UnclassifiedRepository::IGNORED),
            'reset' => $this->unclassified->setStatus($id, UnclassifiedRepository::NEW),
            'delete' => $this->unclassified->delete($id),
        };
        $this->catalog->forgetDecided();

        return new JsonResponse(['ok' => true], 200, ['Cache-Control' => 'no-store']);
    }

    /**
     * File name of the CSV export; says so when the export limit leaves out older rows.
     */
    public static function csvName(int $total, int $max = LogRepository::EXPORT_MAX): string
    {
        return 'mignuti-consent-log-' . \gmdate('Ymd-His') . ($total > $max ? '-newest-' . $max . '-of-' . $total : '') . '.csv';
    }

    /**
     * @return array<string, mixed>
     */
    private static function filter(Request $request): array
    {
        $since = (string) $request->query->get('since', '');

        return [
            'since' => \preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) === 1 ? (int) \strtotime($since . ' 00:00:00 UTC') : 0,
            'action' => (string) $request->query->get('action', ''),
            'id' => (string) $request->query->get('id', ''),
        ];
    }

    /**
     * One CSV line (semicolon, double quotes doubled, quoted when needed – same output as fputcsv).
     *
     * @param list<mixed> $fields
     */
    private static function csvLine(array $fields): string
    {
        $out = [];
        foreach ($fields as $f) {
            $f = (string) $f;
            // No formula injection when the file is opened in a spreadsheet program.
            if (\preg_match('/^[=+\-@\t\r]/', $f) === 1) {
                $f = '\'' . $f;
            }
            $out[] = \strpbrk($f, ";\"\n\r\t ") !== false ? '"' . \str_replace('"', '""', $f) . '"' : $f;
        }

        return \implode(';', $out) . "\n";
    }

    /**
     * Spreadsheet formula injection: values starting with =, +, -, @ get a leading apostrophe.
     */
    private static function csvSafe(string $v): string
    {
        return $v !== '' && \str_contains('=+-@', $v[0]) ? '\'' . $v : $v;
    }
}
