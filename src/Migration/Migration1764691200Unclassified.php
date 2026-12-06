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
 * Names of cookies / storage items that browsers found but no service declares (see Log\UnclassifiedRepository).
 * Only name, type, dates, counter and the admin's decision – no values, no IP address.
 */
class Migration1764691200Unclassified extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1764691200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS `mignuti_consent_unclassified` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `name` VARCHAR(100) NOT NULL,
                `type` CHAR(1) NOT NULL,
                `first_seen` INT UNSIGNED NOT NULL,
                `last_seen` INT UNSIGNED NOT NULL,
                `hits` INT UNSIGNED NOT NULL DEFAULT 1,
                `status` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `target` VARCHAR(20) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_name_type` (`name`, `type`),
                KEY `idx_status` (`status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
