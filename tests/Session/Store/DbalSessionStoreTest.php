<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session\Store;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use ForestCityLabs\Framework\Session\Store\DbalSessionStore;
use ForestCityLabs\Framework\Session\Store\PrunableSessionStoreInterface;
use ForestCityLabs\Framework\Tests\Fixture\Clock\TestClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(DbalSessionStore::class)]
#[Group('session')]
class DbalSessionStoreTest extends PrunableSessionStoreTestCase
{
    private TestClock $clock;
    private Connection $connection;

    protected function setUp(): void
    {
        $this->clock = new TestClock();
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        (new DbalSessionStore($this->connection, $this->clock))->createTable();
    }

    protected function createStore(): PrunableSessionStoreInterface
    {
        return new DbalSessionStore($this->connection, $this->clock);
    }

    protected function advance(int $seconds): void
    {
        $this->clock->advance($seconds);
    }

    #[Test]
    public function rewritingAnUnchangedRowKeepsIt(): void
    {
        $store = $this->createStore();
        $store->write('key', 'payload', 60);
        $store->write('key', 'payload', 60);

        $this->assertSame('payload', $store->read('key'));
    }

    #[Test]
    public function createTableIsSafeToRunTwice(): void
    {
        $this->createStore()->createTable();

        $this->assertTrue($this->connection->createSchemaManager()->tableExists('sessions'));
    }

    #[Test]
    public function configureSchemaAddsTheTableForMigrations(): void
    {
        $schema = new Schema();
        $store = new DbalSessionStore($this->connection, $this->clock, 'app_sessions');
        $store->configureSchema($schema);
        $store->configureSchema($schema);

        $table = $schema->getTable('app_sessions');
        foreach (['id', 'payload', 'expires'] as $column) {
            $this->assertTrue($table->hasColumn($column), $column);
        }
    }
}
