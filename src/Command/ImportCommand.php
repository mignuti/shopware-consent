<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Command;

use Mignuti\Consent\Import\Importer;
use Mignuti\Consent\License\License;
use Mignuti\Consent\Scan\Scanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/console mignuti-consent:import <salesChannelId> --cookiebot=<domain group ID> [--referer=host] [--file=cc.js]
 * [--apply] – shows how the Cookiebot services map to the catalog; --apply writes all rows into the settings of the
 * channel. --file reads a saved cc.js instead of fetching it (tests, offline).
 */
#[AsCommand(name: 'mignuti-consent:import', description: 'Imports the services of a Cookiebot configuration (Mignuti Consent)')]
final class ImportCommand extends Command
{
    public function __construct(
        private readonly Importer $importer,
        private readonly Scanner $scanner,
        private readonly License $license,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('salesChannelId', InputArgument::REQUIRED, 'Sales channel ID');
        $this->addOption('cookiebot', null, InputOption::VALUE_REQUIRED, 'Cookiebot domain group ID (CBID)');
        $this->addOption('referer', null, InputOption::VALUE_REQUIRED, 'Domain registered in the Cookiebot domain group (default: first domain of the channel)');
        $this->addOption('file', null, InputOption::VALUE_REQUIRED, 'Read cc.js from this file instead of fetching it');
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Write all rows into the settings');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->license->pro()) {
            $output->writeln('<error>The import is a function of Mignuti Consent Pro. Licence key: Extensions → Mignuti Consent → Configure.</error>');

            return self::FAILURE;
        }
        $channel = \strtolower((string) $input->getArgument('salesChannelId'));
        $known = null;
        foreach ($this->scanner->channels() as $c) {
            if ($c['id'] === $channel) {
                $known = $c;
            }
        }
        if ($known === null) {
            $output->writeln('<error>Unknown storefront sales channel.</error>');

            return self::FAILURE;
        }
        $file = (string) $input->getOption('file');
        try {
            $js = $file !== ''
                ? (string) \file_get_contents($file)
                : $this->importer->fetchCookiebot((string) $input->getOption('cookiebot'), (string) ($input->getOption('referer') ?: $known['domains'][0]));
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return self::FAILURE;
        }
        $preview = $this->importer->preview($channel, 'cookiebot', Importer::parseCookiebot($js));
        foreach ($preview['rows'] as $r) {
            $output->writeln(\sprintf('  %2d %-30s → %-28s %-12s %d cookies', $r['i'], $r['name'], $r['key'] !== '' ? $r['key'] : '(own service)', $r['category'], $r['cookies']));
        }
        if ($preview['rows'] === []) {
            $output->writeln('No services found.');
        }
        if ($input->getOption('apply') && $preview['rows'] !== []) {
            $res = $this->importer->apply($channel, \array_column($preview['rows'], 'i'), $this->scanner);
            $output->writeln(\sprintf('applied: %d catalog services, %d own services', $res['catalog'], $res['custom']));
        }

        return self::SUCCESS;
    }
}
