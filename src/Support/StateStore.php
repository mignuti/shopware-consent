<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Support;

use Doctrine\DBAL\Connection;

/**
 * Small key/value store for the working state of the admin tools (table mignuti_consent_state): site scan per sales
 * channel, import preview. JSON values with an expiry; expired rows are removed on write.
 */
final class StateStore
{
    public const TABLE = 'mignuti_consent_state';

    public function __construct(private readonly Connection $db)
    {
    }

    public function get(string $name): mixed
    {
        try {
            $v = $this->db->fetchOne('SELECT `value` FROM `' . self::TABLE . '` WHERE `name` = ? AND `expires` > ?', [$name, \time()]);
        } catch (\Throwable) {
            return null;
        }

        return \is_string($v) ? \json_decode($v, true) : null;
    }

    public function set(string $name, mixed $value, int $ttl): void
    {
        $json = \json_encode($value, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);
        if (!\is_string($json)) {
            return;
        }
        try {
            $this->db->executeStatement(
                'INSERT INTO `' . self::TABLE . '` (`name`, `value`, `expires`) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`), `expires` = VALUES(`expires`)',
                [$name, $json, \time() + $ttl]
            );
            $this->db->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `expires` <= ?', [\time()]);
        } catch (\Throwable) {
        }
    }

    /**
     * Counts one hit for $name within a window of $ttl seconds and returns the new count (0 if the table is not
     * reachable – callers then do not block). Atomic in MySQL/MariaDB; independent of the object cache, which is not
     * shared across requests in every setup (e.g. 6.7 dev, array adapter).
     */
    public function hit(string $name, int $ttl): int
    {
        $now = \time();
        try {
            $this->db->executeStatement(
                'INSERT INTO `' . self::TABLE . '` (`name`, `value`, `expires`) VALUES (?, \'1\', ?)
                 ON DUPLICATE KEY UPDATE
                   `value` = IF(`expires` <= ?, \'1\', CAST(CAST(`value` AS UNSIGNED) + 1 AS CHAR)),
                   `expires` = IF(`expires` <= ?, VALUES(`expires`), `expires`)',
                [$name, $now + $ttl, $now, $now]
            );
            // Expired rows (old counters, old scans) are removed now and then on this hot path.
            if (\random_int(1, 50) === 1) {
                $this->db->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `expires` <= ?', [$now]);
            }
            $v = $this->db->fetchOne('SELECT `value` FROM `' . self::TABLE . '` WHERE `name` = ?', [$name]);
        } catch (\Throwable) {
            return 0;
        }

        return (int) $v;
    }

    public function delete(string $name): void
    {
        try {
            $this->db->executeStatement('DELETE FROM `' . self::TABLE . '` WHERE `name` = ?', [$name]);
        } catch (\Throwable) {
        }
    }
}
