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
 * Index for the retention per sales channel (Log\LogRepository::purge()): the list of sales channels in the consent log
 * was a full table scan.
 */
class Migration1796832000LogChannelIndex extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796832000;
    }

    public function update(Connection $connection): void
    {
        if ($connection->fetchOne('SHOW INDEX FROM `mignuti_consent_log` WHERE Key_name = \'idx_channel_crdate\'') !== false) {
            return;
        }
        $connection->executeStatement('ALTER TABLE `mignuti_consent_log` ADD INDEX `idx_channel_crdate` (`sales_channel`, `crdate`)');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
