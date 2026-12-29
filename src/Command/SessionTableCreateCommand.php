<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Command;

use ForestCityLabs\Framework\Session\Store\DbalSessionStore;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class SessionTableCreateCommand extends Command
{
    public function __construct(
        private DbalSessionStore $store,
    ) {
        parent::__construct('session:create-table');
        $this->setDescription('Create the database table for the DBAL session store.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->store->createTable();
        (new SymfonyStyle($input, $output))->success('Created the session table.');

        return Command::SUCCESS;
    }
}
