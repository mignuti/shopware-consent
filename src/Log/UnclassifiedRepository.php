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
 * Names of cookies and storage items that browsers found in the shop but that no service in the dialog declares
 * (table mignuti_consent_unclassified, same idea as typo3/mignuti_consent and the JTL plugin). Only name, type, dates
 * and a counter – no values, no IP address. The admin assigns a name to a category or ignores it; both are then known
 * to the browser check, assigned names appear in the dialog under "Details".
 */
final class UnclassifiedRepository
{
    public const TABLE = 'mignuti_consent_unclassified';
    public const NEW = 0;
    public const ASSIGNED = 1;
    public const IGNORED = 2;
    /**
     * Upper limit of rows, so a flood of invented names cannot fill the table.
     */
    public const MAX_ROWS = 500;
    /**
     * New names per hour (all clients together), so a flood from many addresses cannot fill the table within hours.
     */
    public const NEW_PER_HOUR = 50;
    public const TYPES = ['c' => 'cookie', 'l' => 'localStorage', 's' => 'sessionStorage'];
    public const TARGETS = ['necessary', 'preferences', 'statistics', 'marketing'];

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Records reported names: known rows get last_seen/hits updated, new ones are inserted while the table has fewer
     * than MAX_ROWS rows and at most NEW_PER_HOUR new ones within an hour – both counted under a lock, so parallel
     * reports cannot overshoot. Returns the number of inserted rows.
     *
     * @param list<array{0: string, 1: string}> $names [name, type c|l|s]
     */
    public function report(array $names): int
    {
        $now = \time();
        $new = [];
        foreach ($names as [$name, $type]) {
            $updated = (int) $this->db->executeStatement(
                'UPDATE `' . self::TABLE . '` SET last_seen = :t, hits = hits + 1 WHERE name = :n AND type = :y',
                ['t' => $now, 'n' => $name, 'y' => $type]
            );
            if ($updated === 0) {
                $new[] = [$name, $type];
            }
        }
        if ($new === []) {
            return 0;
        }

        return NamedLock::run($this->db, 'unclassified', function () use ($new, $now): int {
            $hour = (int) $this->db->fetchOne('SELECT COUNT(*) FROM `' . self::TABLE . '` WHERE first_seen >= :t', ['t' => $now - 3600]);
            $room = \min(self::MAX_ROWS - $this->count(), self::NEW_PER_HOUR - $hour);
            $inserted = 0;
            foreach ($new as [$name, $type]) {
                if ($inserted >= $room) {
                    break;
                }
                $inserted += (int) $this->db->executeStatement(
                    'INSERT IGNORE INTO `' . self::TABLE . '` (name, type, first_seen, last_seen, hits, status, target)
                     VALUES (:n, :y, :t, :t, 1, 0, \'\')',
                    ['n' => $name, 'y' => $type, 't' => $now]
                );
            }

            return $inserted;
        });
    }

    /**
     * Rows for the admin module: new first, then by last report.
     *
     * @return list<array<string, mixed>>
     */
    public function list(int $limit = 200): array
    {
        return $this->db->fetchAllAssociative(
            'SELECT id, name, type, first_seen, last_seen, hits, status, target FROM `' . self::TABLE . '`
             ORDER BY status ASC, last_seen DESC LIMIT ' . \max(1, \min(self::MAX_ROWS, $limit))
        );
    }

    /**
     * Assigned and ignored rows (dialog data and the browser check).
     *
     * @return list<array{name: string, type: string, status: int, target: string}>
     */
    public function decided(): array
    {
        $out = [];
        foreach ($this->db->fetchAllAssociative(
            'SELECT name, type, status, target FROM `' . self::TABLE . '` WHERE status > 0 ORDER BY name LIMIT ' . self::MAX_ROWS
        ) as $r) {
            $out[] = ['name' => (string) $r['name'], 'type' => (string) $r['type'], 'status' => (int) $r['status'], 'target' => (string) $r['target']];
        }

        return $out;
    }

    public function setStatus(int $id, int $status, string $target = ''): void
    {
        $this->db->executeStatement(
            'UPDATE `' . self::TABLE . '` SET status = :s, target = :g WHERE id = :id',
            ['s' => $status, 'g' => $status === self::ASSIGNED && \in_array($target, self::TARGETS, true) ? $target : '', 'id' => $id]
        );
    }

    public function delete(int $id): void
    {
        $this->db->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE id = :id', ['id' => $id]);
    }

    public function countNew(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM `' . self::TABLE . '` WHERE status = 0');
    }

    /**
     * Same rule as typo3/mignuti_consent ServiceCatalog::cookieName(): printable ASCII, no separators.
     */
    public static function cookieName(string $name): string
    {
        $name = \trim($name);

        return \preg_match('/^[\x21-\x7E]{1,100}$/', $name) === 1 && \strpbrk($name, ';,="\\<>') === false ? $name : '';
    }

    private function count(): int
    {
        return (int) $this->db->fetchOne('SELECT COUNT(*) FROM `' . self::TABLE . '`');
    }
}
