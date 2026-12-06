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
 * Consent proof table (see Log\LogRepository): no IP address, no user agent; hash chain columns prev_hash/entry_hash.
 */
class Migration1764604800ConsentLog extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1764604800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(
            'CREATE TABLE IF NOT EXISTS `mignuti_consent_log` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `crdate` INT UNSIGNED NOT NULL,
                `sales_channel` VARCHAR(32) NOT NULL DEFAULT \'\',
                `consent_id` CHAR(32) NOT NULL,
                `config_version` VARCHAR(20) NOT NULL,
                `preferences` TINYINT(1) NOT NULL DEFAULT 0,
                `statistics` TINYINT(1) NOT NULL DEFAULT 0,
                `marketing` TINYINT(1) NOT NULL DEFAULT 0,
                `action` VARCHAR(10) NOT NULL,
                `language` VARCHAR(2) NOT NULL DEFAULT \'\',
                `page` VARCHAR(255) NOT NULL DEFAULT \'\',
                `prev_hash` CHAR(64) NOT NULL,
                `entry_hash` CHAR(64) NOT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_crdate` (`crdate`),
                KEY `idx_consent` (`consent_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
