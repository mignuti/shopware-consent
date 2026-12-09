<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

/*
 * Services (PHP format – XML service configuration is deprecated since Symfony 7.4 / Shopware 6.7). No autowiring,
 * every class is listed. kernel.reset clears per-request state in long-running workers.
 */

use Doctrine\DBAL\Connection;
use Mignuti\Consent\Command\ImportCommand;
use Mignuti\Consent\Command\ScanCommand;
use Mignuti\Consent\Controller\AdminLogController;
use Mignuti\Consent\Controller\AdminToolsController;
use Mignuti\Consent\Controller\ConsentController;
use Mignuti\Consent\Import\Importer;
use Mignuti\Consent\License\License;
use Mignuti\Consent\Log\LogRepository;
use Mignuti\Consent\Log\UnclassifiedRepository;
use Mignuti\Consent\Scan\Scanner;
use Mignuti\Consent\Storefront\Catalog;
use Mignuti\Consent\Storefront\CookieMap;
use Mignuti\Consent\Storefront\Renderer;
use Mignuti\Consent\Storefront\StorefrontSubscriber;
use Mignuti\Consent\Support\Settings;
use Mignuti\Consent\Support\StateStore;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Storefront\Framework\Cookie\CookieProviderInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(Settings::class)
        ->args([service(SystemConfigService::class)])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(LogRepository::class)
        ->args([service(Connection::class), param('kernel.secret')]);

    $services->set(UnclassifiedRepository::class)
        ->args([service(Connection::class)]);

    // 6.5–6.7: legacy provider (deprecated in 6.7.3, removed in 6.8); 6.7.3+: core provider (also CookieGroupCollectEvent).
    $services->set(CookieMap::class)
        ->args([
            service(CookieProviderInterface::class)->nullOnInvalid(), // @phpstan-ignore classConstant.deprecatedInterface
            service('Shopware\Core\Content\Cookie\Service\CookieProvider')->nullOnInvalid(),
            service('request_stack'),
        ]);

    $services->set(Catalog::class)
        ->args([service(CookieMap::class), service('translator'), service(UnclassifiedRepository::class), service('cache.object')]);

    $services->set(Renderer::class)
        ->args([service(CookieMap::class), service(Catalog::class), service('translator'), service('router'), service('assets.packages')]);

    $services->set(StorefrontSubscriber::class)
        ->args([service(Settings::class), service(Renderer::class), service(SystemConfigService::class), service(Scanner::class)])
        ->tag('kernel.event_subscriber')
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(ConsentController::class)
        ->public()
        ->args([
            service(Settings::class),
            service(LogRepository::class),
            service(UnclassifiedRepository::class),
            service(Renderer::class),
            service(Catalog::class),
            service(StateStore::class),
            service('logger'),
        ])
        ->tag('controller.service_arguments');

    $services->set(Scanner::class)
        ->args([service(Connection::class), service(StateStore::class), service(SystemConfigService::class), param('kernel.secret')]);

    $services->set(Importer::class)
        ->args([service(Connection::class), service(StateStore::class), service(SystemConfigService::class)]);

    $services->set(StateStore::class)
        ->args([service(Connection::class)]);

    $services->set(License::class)
        ->args([service(SystemConfigService::class), service(Connection::class), service('request_stack'), param('kernel.environment')])
        ->tag('kernel.reset', ['method' => 'reset']);

    $services->set(ScanCommand::class)
        ->args([service(Scanner::class), service(License::class)])
        ->tag('console.command');

    $services->set(ImportCommand::class)
        ->args([service(Importer::class), service(Scanner::class), service(License::class)])
        ->tag('console.command');

    $services->set(AdminToolsController::class)
        ->public()
        ->args([service(Scanner::class), service(Importer::class), service(License::class)])
        ->tag('controller.service_arguments');

    $services->set(AdminLogController::class)
        ->public()
        ->args([service(LogRepository::class), service(UnclassifiedRepository::class), service(Catalog::class), service(License::class), service(StateStore::class)])
        ->tag('controller.service_arguments');
};
