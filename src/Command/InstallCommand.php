<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Command;

use MartCode\AdvancedSearch\SavedSearch\DbalSavedSearchStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates what saved searches need, once.
 *
 * A console command rather than a composer hook. `composer install` runs in CI,
 * in build images and on machines with no database and no secrets; a DDL
 * statement that fails there takes the whole dependency installation down, and
 * `--no-scripts` - which this project's own deploy uses - skips it silently
 * while everyone assumes it ran.
 *
 * Safe to run repeatedly: it asks the schema manager whether the table is
 * there and does nothing when it is.
 */
#[AsCommand(
    name: 'martcode:advanced-search:install',
    description: 'Creates the saved-search table if it is not already there.',
)]
final class InstallCommand extends Command
{
    public function __construct(private readonly ?DbalSavedSearchStore $store = null)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($this->store === null) {
            $io->note(
                'Saved searches are switched off, or this application supplies its own store. '
                . 'Nothing to install.'
            );

            return Command::SUCCESS;
        }

        if ($this->store->install()) {
            $io->success(sprintf('Created "%s".', $this->store->table()));
        } else {
            $io->info(sprintf('"%s" is already there; nothing to do.', $this->store->table()));
        }

        return Command::SUCCESS;
    }
}
