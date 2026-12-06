<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Working state of the admin tools (site scan per sales channel, import preview) – see Support\StateStore.
 * Not in the object cache: that one may live per request only (Shopware 6.7 dev) or be cleared any time.
 */
class Migration1764864000State extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1764864000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS `mignuti_consent_state` (
                `name` VARCHAR(80) NOT NULL,
                `value` MEDIUMTEXT NOT NULL,
                `expires` INT UNSIGNED NOT NULL,
                PRIMARY KEY (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
