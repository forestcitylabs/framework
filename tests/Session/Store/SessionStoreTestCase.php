<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session\Store;

use ForestCityLabs\Framework\Session\Store\SessionStoreInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The behaviour every session store must have. Extend this for each store.
 */
abstract class SessionStoreTestCase extends TestCase
{
    abstract protected function createStore(): SessionStoreInterface;

    /**
     * Move the store's notion of time forward.
     */
    abstract protected function advance(int $seconds): void;

    #[Test]
    public function readsWhatWasWritten(): void
    {
        $store = $this->createStore();
        $store->write('key', 'payload', 60);

        $this->assertSame('payload', $store->read('key'));
    }

    #[Test]
    public function missingKeysReadAsNull(): void
    {
        $this->assertNull($this->createStore()->read('missing'));
    }

    #[Test]
    public function writeReplacesThePayload(): void
    {
        $store = $this->createStore();
        $store->write('key', 'first', 60);
        $store->write('key', 'second', 60);

        $this->assertSame('second', $store->read('key'));
    }

    #[Test]
    public function entriesExpireAfterTheirTtl(): void
    {
        $store = $this->createStore();
        $store->write('key', 'payload', 60);

        $this->advance(59);
        $this->assertSame('payload', $store->read('key'));

        $this->advance(1);
        $this->assertNull($store->read('key'));
    }

    #[Test]
    public function touchExtendsTheTtl(): void
    {
        $store = $this->createStore();
        $store->write('key', 'payload', 60);

        $this->advance(50);
        $store->touch('key', 60);
        $this->advance(50);

        $this->assertSame('payload', $store->read('key'));
    }

    #[Test]
    public function touchDoesNotRestoreAnExpiredEntry(): void
    {
        $store = $this->createStore();
        $store->write('key', 'payload', 60);

        $this->advance(60);
        $store->touch('key', 60);

        $this->assertNull($store->read('key'));
    }

    #[Test]
    public function deleteRemovesTheEntry(): void
    {
        $store = $this->createStore();
        $store->write('key', 'payload', 60);
        $store->delete('key');
        $store->delete('missing');

        $this->assertNull($store->read('key'));
    }
}
