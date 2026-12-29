<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Command;

use ForestCityLabs\Framework\Command\SessionPruneCommand;
use ForestCityLabs\Framework\Session\Store\PrunableSessionStoreInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SessionPruneCommand::class)]
#[Group('session')]
class SessionPruneCommandTest extends TestCase
{
    #[Test]
    public function reportsHowManySessionsWereRemoved(): void
    {
        $store = $this->createMock(PrunableSessionStoreInterface::class);
        $store->expects($this->once())->method('prune')->willReturn(3);

        $tester = new CommandTester(new SessionPruneCommand($store));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertStringContainsString('Removed 3 expired sessions.', $tester->getDisplay());
    }
}
