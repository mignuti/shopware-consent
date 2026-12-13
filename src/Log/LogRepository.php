<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Log;

use Doctrine\DBAL\Connection;
use Mignuti\Consent\Support\NamedLock;

/**
 * Consent proof table mignuti_consent_log (Migration/). Append-only from the storefront; rows are only deleted after
 * the retention period. Stores no IP address and no user agent.
 *
 * Hash chain (shows accidental and simple later changes; whoever can write to the database can recompute it – no proof
 * against that; same scheme as typo3/mignuti_consent and the JTL plugin): every row stores the hash of
 * its predecessor (prev_hash) and entry_hash = SHA-256(prev_hash | canonical row data). The first row chains to an
 * anchor derived from the shop's APP_SECRET. Changing, inserting or deleting a row in the middle breaks the chain from
 * that row on (verifyChain()). Deleting the oldest rows (retention) only shortens it.
 *
 * Retention is set per sales channel, the chain covers all of them: an expired row that still has a row to be kept
 * before it is sealed instead of deleted (action 'purged': decision, consent ID, language and page removed, only time,
 * sales channel and the two hashes stay, signed with the shop secret). It goes once the rows before it have expired.
 */
final class LogRepository
{
    public const TABLE = 'mignuti_consent_log';
    public const ACTIONS = ['accept', 'reject', 'save', 'api'];

    /**
     * Upper limit of the CSV export; when it applies, the NEWEST rows are exported.
     */
    public const EXPORT_MAX = 1000000;

    private const MAX_BREAKS = 200;
    private const PURGED = 'purged';
    private const SEAL_PER_RUN = 200;
    private const FIELDS = ['crdate', 'sales_channel', 'consent_id', 'config_version', 'preferences', 'statistics', 'marketing', 'action', 'language', 'page'];

    public function __construct(private readonly Connection $db, private readonly string $secret)
    {
    }

    /**
     * @param array{sales_channel: string, consent_id: string, config_version: string, preferences: int, statistics: int, marketing: int, action: string, language: string, page: string} $row
     */
    public function add(array $row): void
    {
        // Two simultaneous decisions must not read the same predecessor (fork of the chain).
        NamedLock::run($this->db, 'chain', function () use ($row): void {
            $row['crdate'] = \time();
            $prev = $this->db->fetchOne('SELECT entry_hash FROM `' . self::TABLE . '` ORDER BY id DESC LIMIT 1');
            $row['prev_hash'] = \is_string($prev) && $prev !== '' ? $prev : $this->anchor();
            $row['entry_hash'] = self::hash($row['prev_hash'], $row);
            $this->db->insert(self::TABLE, $row);
        });
    }

    /**
     * Removes the rows whose retention period is over – every sales channel has its own. Returns the number of rows.
     *
     * @param callable(string): int $daysFor sales channel ID ('' = unknown) → retention in days (0 = keep)
     */
    public function purge(callable $daysFor): int
    {
        $expired = [];
        $params = [];
        foreach ($this->db->fetchFirstColumn('SELECT DISTINCT sales_channel FROM `' . self::TABLE . '`') as $i => $channel) {
            $days = $daysFor((string) $channel);
            if ($days > 0) {
                $expired[] = '(sales_channel = :c' . $i . ' AND crdate < :t' . $i . ')';
                $params['c' . $i] = (string) $channel;
                $params['t' . $i] = \time() - $days * 86400;
            }
        }
        if ($expired === []) {
            return 0;
        }
        $where = '(' . \implode(' OR ', $expired) . ')';

        return NamedLock::run($this->db, 'chain', function () use ($where, $params): int {
            $keep = $this->db->fetchOne('SELECT id FROM `' . self::TABLE . '` WHERE NOT ' . $where . ' ORDER BY id ASC LIMIT 1', $params);
            $n = (int) $this->db->executeStatement(
                'DELETE FROM `' . self::TABLE . '` WHERE ' . $where . ($keep !== false ? ' AND id < ' . (int) $keep : ''),
                $params
            );
            if ($keep === false) {
                return $n;
            }
            $rows = $this->db->fetchAllAssociative(
                'SELECT id, crdate, sales_channel, prev_hash, entry_hash FROM `' . self::TABLE . '` WHERE ' . $where
                . ' AND action <> \'' . self::PURGED . '\' ORDER BY id ASC LIMIT ' . self::SEAL_PER_RUN,
                $params
            );
            foreach ($rows as $r) {
                $n += (int) $this->db->update(self::TABLE, [
                    'consent_id' => $this->seal($r), 'config_version' => '', 'preferences' => 0, 'statistics' => 0,
                    'marketing' => 0, 'action' => self::PURGED, 'language' => '', 'page' => '',
                ], ['id' => (int) $r['id']]);
            }

            return $n;
        });
    }

    /**
     * @param array<string, mixed> $filter since (timestamp), action, id (hex prefix)
     *
     * @return list<array<string, mixed>>
     */
    public function search(array $filter, int $limit, int $offset): array
    {
        [$where, $params] = $this->where($filter);

        return $this->db->fetchAllAssociative(
            'SELECT id, crdate, sales_channel, consent_id, config_version, preferences, statistics, marketing, action, language, page, entry_hash'
            . ' FROM `' . self::TABLE . '`' . $where . ' ORDER BY id DESC LIMIT ' . \max(1, \min(500, $limit))
            . ' OFFSET ' . \max(0, $offset),
            $params
        );
    }

    /**
     * @param array<string, mixed> $filter
     */
    public function count(array $filter): int
    {
        [$where, $params] = $this->where($filter);

        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM `' . self::TABLE . '`' . $where, $params);
    }

    /**
     * Decisions per action since $since.
     *
     * @return array<string, int>
     */
    public function stats(int $since): array
    {
        $out = \array_fill_keys(self::ACTIONS, 0);
        foreach ($this->db->fetchAllAssociative(
            'SELECT action, COUNT(*) AS n FROM `' . self::TABLE . '` WHERE crdate >= :s AND action <> \'' . self::PURGED . '\' GROUP BY action',
            ['s' => $since]
        ) as $r) {
            $out[(string) $r['action']] = (int) $r['n'];
        }

        return $out;
    }

    /**
     * Calls $callback for every matching row (oldest first), in batches – for the CSV export. If more than $max rows
     * match, only the NEWEST $max rows are passed.
     *
     * @param array<string, mixed> $filter
     */
    public function each(array $filter, callable $callback, int $max = self::EXPORT_MAX): int
    {
        $last = 0;
        $n = 0;
        if ($this->count($filter) > $max) {
            [$where, $params] = $this->where($filter);
            $first = $this->db->fetchOne(
                'SELECT id FROM `' . self::TABLE . '`' . $where . ' ORDER BY id DESC LIMIT 1 OFFSET ' . \max(0, $max - 1),
                $params
            );
            $last = \max(0, (int) $first - 1);
        }
        do {
            [$where, $params] = $this->where($filter);
            $params['last'] = $last;
            $rows = $this->db->fetchAllAssociative(
                'SELECT * FROM `' . self::TABLE . '`' . $where . ' AND id > :last ORDER BY id ASC LIMIT 1000',
                $params
            );
            foreach ($rows as $r) {
                $last = (int) $r['id'];
                $callback($r);
                if (++$n >= $max) {
                    return $n;
                }
            }
        } while (\count($rows) === 1000);

        return $n;
    }

    /**
     * Verifies the hash chain over the whole table. Does not stop at a break: all breaks are counted, the first
     * MAX_BREAKS IDs are listed (checked = intact rows, purged = of these, sealed after their retention period).
     *
     * @return array{ok: bool, checked: int, breakId: int, breaks: list<int>, breakCount: int, purged: int, shortened: bool, firstDate: int}
     */
    public function verifyChain(): array
    {
        $result = ['ok' => true, 'checked' => 0, 'breakId' => 0, 'breaks' => [], 'breakCount' => 0, 'purged' => 0, 'shortened' => false, 'firstDate' => 0];
        $expectedPrev = null;
        $last = 0;
        do {
            $rows = $this->db->fetchAllAssociative(
                'SELECT * FROM `' . self::TABLE . '` WHERE id > :last ORDER BY id ASC LIMIT 1000',
                ['last' => $last]
            );
            foreach ($rows as $r) {
                $last = (int) $r['id'];
                if ($expectedPrev === null) {
                    $result['firstDate'] = (int) $r['crdate'];
                    $result['shortened'] = !\hash_equals($this->anchor(), (string) $r['prev_hash']);
                }
                $prevOk = $expectedPrev === null || \hash_equals($expectedPrev, (string) $r['prev_hash']);
                $purged = $r['action'] === self::PURGED;
                $hashOk = $purged ? \hash_equals($this->seal($r), (string) $r['consent_id'])
                    : \hash_equals(self::hash((string) $r['prev_hash'], $r), (string) $r['entry_hash']);
                if (!$prevOk || !$hashOk) {
                    $result['ok'] = false;
                    if ($result['breakCount']++ === 0) {
                        $result['breakId'] = $last;
                    }
                    if (\count($result['breaks']) < self::MAX_BREAKS) {
                        $result['breaks'][] = $last;
                    }
                } else {
                    ++$result['checked'];
                    $result['purged'] += $purged ? 1 : 0;
                }
                // Continue with the stored hash, so one changed row is reported once.
                $expectedPrev = (string) $r['entry_hash'];
            }
        } while (\count($rows) === 1000);

        return $result;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function hash(string $prev, array $row): string
    {
        $data = \array_map(static fn (string $f): string => (string) ($row[$f] ?? ''), self::FIELDS);

        return \hash('sha256', $prev . '|' . \implode('|', $data));
    }

    public function anchor(): string
    {
        return \hash_hmac('sha256', 'mignuti_consent genesis', $this->secret !== '' ? $this->secret : 'mignuti_consent');
    }

    /**
     * Signature of a sealed row (stored in place of its consent ID): nobody without the shop secret can seal rows.
     *
     * @param array<string, mixed> $r
     */
    private function seal(array $r): string
    {
        return \substr(\hash_hmac(
            'sha256',
            'purged|' . $r['id'] . '|' . $r['crdate'] . '|' . $r['sales_channel'] . '|' . $r['prev_hash'] . '|' . $r['entry_hash'],
            $this->anchor()
        ), 0, 32);
    }

    /**
     * @param array<string, mixed> $f
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function where(array $f): array
    {
        $parts = ['action <> \'' . self::PURGED . '\''];
        $params = [];
        $since = (int) ($f['since'] ?? 0);
        if ($since > 0) {
            $parts[] = 'crdate >= :since';
            $params['since'] = $since;
        }
        $action = (string) ($f['action'] ?? '');
        if (\in_array($action, self::ACTIONS, true)) {
            $parts[] = 'action = :action';
            $params['action'] = $action;
        }
        $id = \strtolower((string) ($f['id'] ?? ''));
        if ($id !== '' && \preg_match('/^[a-f0-9]{1,32}$/', $id) === 1) {
            $parts[] = 'consent_id LIKE :cid';
            $params['cid'] = $id . '%';
        }

        return [' WHERE ' . \implode(' AND ', $parts), $params];
    }
}
