<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session\Store;

use ForestCityLabs\Framework\Session\Store\InMemorySessionStore;
use ForestCityLabs\Framework\Session\Store\SessionStoreInterface;
use ForestCityLabs\Framework\Tests\Fixture\Clock\TestClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

#[CoversClass(InMemorySessionStore::class)]
#[Group('session')]
class InMemorySessionStoreTest extends SessionStoreTestCase
{
    private TestClock $clock;

    protected function setUp(): void
    {
        $this->clock = new TestClock();
    }

    protected function createStore(): SessionStoreInterface
    {
        return new InMemorySessionStore($this->clock);
    }

    protected function advance(int $seconds): void
    {
        $this->clock->advance($seconds);
    }
}
