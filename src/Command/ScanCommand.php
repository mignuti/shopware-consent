<?php

/**
 * Mignuti Consent – Shopware 6 plugin. Copyright (c) 2026 Mignuti Media, Eduard Ditler, Lahnstein, Germany.
 *
 * @license   GPL-2.0-or-later
 */

declare(strict_types=1);

namespace Mignuti\Consent\Command;

use Mignuti\Consent\License\License;
use Mignuti\Consent\Scan\Scanner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/console mignuti-consent:scan [salesChannelId] [--apply] – site scan of one storefront sales channel (default:
 * every one); --apply adds the found catalog services to the setting "services" of the channel. Can be scheduled
 * (cron). Same scan as in the admin module.
 */
#[AsCommand(name: 'mignuti-consent:scan', description: 'Scans the pages of a sales channel for third-party services (Mignuti Consent)')]
final class ScanCommand extends Command
{
    public function __construct(
        private readonly Scanner $scanner,
        private readonly License $license,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('salesChannelId', InputArgument::OPTIONAL, 'Sales channel ID (default: all storefront channels)');
        $this->addOption('apply', null, InputOption::VALUE_NONE, 'Add the found services to the setting "services"');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->license->pro()) {
            $output->writeln('<error>The site scan is a function of Mignuti Consent Pro. Licence key: Extensions → Mignuti Consent → Configure.</error>');

            return self::FAILURE;
        }
        $want = \strtolower((string) $input->getArgument('salesChannelId'));
        $done = 0;
        foreach ($this->scanner->channels() as $c) {
            if ($want !== '' && $c['id'] !== $want) {
                continue;
            }
            ++$done;
            $state = $this->scanner->run($c['id']);
            $output->writeln(\sprintf('<info>%s</info> (%s): %d pages scanned, %d failed', $c['name'], $c['id'], (int) $state['scanned'], (int) $state['failed']));
            if (($state['error'] ?? '') !== '') {
                $output->writeln('  error: ' . $state['error']);
            }
            $keys = [];
            $cats = [];
            foreach ($this->scanner->suggestions($c['id']) as $s) {
                $output->writeln(\sprintf('  %s %-14s %-12s %d× %s', $s['active'] ? '✓' : '+', $s['key'], $s['category'], $s['count'], $s['firstPage']));
                if (!$s['active']) {
                    $keys[] = $s['key'];
                    $cats[$s['key']] = $s['category'];
                }
            }
            foreach ((array) ($state['hosts'] ?? []) as $host => $h) {
                $output->writeln(\sprintf('  ? %-30s %s %d×', $host, $h['label'], (int) $h['count']));
            }
            if ($input->getOption('apply') && $keys !== []) {
                $n = $this->scanner->apply($c['id'], $keys, $cats);
                $output->writeln(\sprintf('  applied: %d', $n));
            }
        }
        if ($done === 0) {
            $output->writeln('<error>No storefront sales channel found.</error>');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
