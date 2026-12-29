<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session\Store;

use ForestCityLabs\Framework\Session\Store\PrunableSessionStoreInterface;
use PHPUnit\Framework\Attributes\Test;

/**
 * The extra behaviour every prunable store must have.
 */
abstract class PrunableSessionStoreTestCase extends SessionStoreTestCase
{
    abstract protected function createStore(): PrunableSessionStoreInterface;

    #[Test]
    public function pruneRemovesOnlyExpiredEntries(): void
    {
        $store = $this->createStore();
        $store->write('short-lived', 'a', 30);
        $store->write('long-lived', 'b', 120);

        $this->advance(60);

        $this->assertSame(1, $store->prune());
        $this->assertSame('b', $store->read('long-lived'));
        $this->assertSame(0, $store->prune());
    }
}
