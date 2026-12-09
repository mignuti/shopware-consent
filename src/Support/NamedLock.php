<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Connections\PrimaryReadReplicaConnection;

/**
 * Runs a callback in one transaction while holding a named MySQL/MariaDB lock (GET_LOCK). Unlike SELECT … FOR UPDATE it
 * also serialises writers while the table is still empty, and never deadlocks with the insert that follows.
 */
final class NamedLock
{
    /**
     * Seconds to wait. If the lock cannot be taken in time, the callback runs anyway: a lost consent proof is worse
     * than a reported fork of the chain.
     */
    private const WAIT = 5;

    /**
     * @template T
     *
     * @param callable(): T $callback
     *
     * @return T
     */
    public static function run(Connection $db, string $name, callable $callback): mixed
    {
        if ($db instanceof PrimaryReadReplicaConnection) {
            // The lock and the read inside it must happen on the server that is written to.
            $db->ensureConnectedToPrimary();
        }
        $key = 'mc_' . $name . '_' . \substr(\hash('sha256', (string) $db->getDatabase()), 0, 32);
        $locked = (int) $db->fetchOne('SELECT GET_LOCK(?, ?)', [$key, self::WAIT]) === 1;
        try {
            $db->beginTransaction();
            try {
                $result = $callback();
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } finally {
            if ($locked) {
                try {
                    $db->fetchOne('SELECT RELEASE_LOCK(?)', [$key]);
                } catch (\Throwable) {
                    // released with the connection anyway
                }
            }
        }

        return $result;
    }
}
