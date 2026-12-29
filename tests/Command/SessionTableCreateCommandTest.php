<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Command;

use Doctrine\DBAL\DriverManager;
use ForestCityLabs\Framework\Command\SessionTableCreateCommand;
use ForestCityLabs\Framework\Session\Store\DbalSessionStore;
use ForestCityLabs\Framework\Tests\Fixture\Clock\TestClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(SessionTableCreateCommand::class)]
#[UsesClass(DbalSessionStore::class)]
#[Group('session')]
class SessionTableCreateCommandTest extends TestCase
{
    #[Test]
    public function createsTheTable(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $store = new DbalSessionStore($connection, new TestClock());

        $tester = new CommandTester(new SessionTableCreateCommand($store));

        $this->assertSame(Command::SUCCESS, $tester->execute([]));
        $this->assertTrue($connection->createSchemaManager()->tableExists('sessions'));
    }
}
