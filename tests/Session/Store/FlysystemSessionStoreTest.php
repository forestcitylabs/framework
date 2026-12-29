<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session\Store;

use ForestCityLabs\Framework\Session\Store\FlysystemSessionStore;
use ForestCityLabs\Framework\Session\Store\PrunableSessionStoreInterface;
use ForestCityLabs\Framework\Tests\Fixture\Clock\TestClock;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\InMemory\InMemoryFilesystemAdapter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(FlysystemSessionStore::class)]
#[Group('session')]
class FlysystemSessionStoreTest extends PrunableSessionStoreTestCase
{
    private TestClock $clock;
    private Filesystem $filesystem;

    protected function setUp(): void
    {
        $this->clock = new TestClock();
        $this->filesystem = new Filesystem(new InMemoryFilesystemAdapter());
    }

    protected function createStore(): PrunableSessionStoreInterface
    {
        return new FlysystemSessionStore($this->filesystem, $this->clock);
    }

    protected function advance(int $seconds): void
    {
        $this->clock->advance($seconds);
    }

    #[Test]
    public function spreadsFilesOverSubdirectories(): void
    {
        $this->createStore()->write('abcdef', 'payload', 60);

        $this->assertTrue($this->filesystem->fileExists('sessions/ab/abcdef'));
    }

    #[Test]
    public function malformedFilesReadAsMissingAndArePruned(): void
    {
        $this->filesystem->write('sessions/ab/abcdef', 'no expiry line');
        $this->filesystem->write('sessions/cd/cdefgh', "soon\npayload");
        $store = $this->createStore();

        $this->assertNull($store->read('abcdef'));
        $this->assertSame(1, $store->prune());
        $this->assertFalse($this->filesystem->fileExists('sessions/cd/cdefgh'));
    }

    #[Test]
    public function rejectsKeysThatCouldEscapeTheDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->createStore()->read('../../etc/passwd');
    }
}
