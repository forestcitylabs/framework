<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Command;

use ForestCityLabs\Framework\Session\Store\PrunableSessionStoreInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

class SessionPruneCommand extends Command
{
    public function __construct(
        private PrunableSessionStoreInterface $store,
    ) {
        parent::__construct('session:prune');
        $this->setDescription('Remove expired sessions from the session store.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $pruned = $this->store->prune();
        (new SymfonyStyle($input, $output))->success(sprintf('Removed %d expired sessions.', $pruned));

        return Command::SUCCESS;
    }
}
