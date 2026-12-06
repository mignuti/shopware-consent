<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent;

use Mignuti\Consent\Log\LogRepository;
use Mignuti\Consent\Log\UnclassifiedRepository;
use Mignuti\Consent\Support\StateStore;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;
use Shopware\Core\Kernel;

/**
 * Mignuti Consent for Shopware 6.5 / 6.6 / 6.7.
 *
 * Shopware loads automatically:
 *  - Resources/config/config.xml    settings (per sales channel)
 *  - Resources/config/services.php  subscribers, storefront + API controllers
 *  - Resources/config/routes.xml    routes of the controllers
 *  - Resources/views                storefront template (banner, scripts, Shopware's own banner switched off)
 *  - Resources/snippet              texts DE/EN (editable in Settings → Snippets)
 *  - Resources/public               banner script/stylesheet (bundles/mignuticonsent/…) and the admin module
 *  - Migration                      tables mignuti_consent_log and mignuti_consent_unclassified
 *
 * Uninstalling without "keep data" drops the plugin's tables (Shopware removes the configuration itself).
 */
class MignutiConsent extends Plugin
{
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);
        if ($uninstallContext->keepUserData()) {
            return;
        }
        // Kernel::getConnection() exists in 6.5–6.7 (the container property is non-null in 6.5, nullable in 6.7)
        $connection = Kernel::getConnection();
        $connection->executeStatement('DROP TABLE IF EXISTS `' . LogRepository::TABLE . '`');
        $connection->executeStatement('DROP TABLE IF EXISTS `' . UnclassifiedRepository::TABLE . '`');
        $connection->executeStatement('DROP TABLE IF EXISTS `' . StateStore::TABLE . '`');
    }
}
