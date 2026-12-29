<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session\Store;

use ForestCityLabs\Framework\Session\Store\PredisSessionStore;
use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Predis\ClientInterface;

/**
 * Checks the commands sent to Redis. Expiry itself is the server's job.
 */
#[CoversClass(PredisSessionStore::class)]
#[Group('session')]
class PredisSessionStoreTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    #[Test]
    public function readsWithGet(): void
    {
        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('get')->with('app:session:key')->andReturn('payload', null);
        $store = new PredisSessionStore($client, 'app:session:');

        $this->assertSame('payload', $store->read('key'));
        $this->assertNull($store->read('key'));
    }

    #[Test]
    public function writesWithAnExpiry(): void
    {
        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('set')->once()->with('session:key', 'payload', 'EX', 60);

        (new PredisSessionStore($client))->write('key', 'payload', 60);
    }

    #[Test]
    public function touchesWithExpire(): void
    {
        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('expire')->once()->with('session:key', 60);

        (new PredisSessionStore($client))->touch('key', 60);
    }

    #[Test]
    public function deletesWithDel(): void
    {
        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('del')->once()->with('session:key');

        (new PredisSessionStore($client))->delete('key');
    }
}
