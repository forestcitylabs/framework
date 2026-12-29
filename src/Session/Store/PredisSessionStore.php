<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session\Store;

use Predis\ClientInterface;

/**
 * Keeps sessions in Redis or Valkey, using the server's expiry for the idle timeout.
 */
final class PredisSessionStore implements SessionStoreInterface
{
    public function __construct(
        private ClientInterface $client,
        private string $prefix = 'session:',
    ) {
    }

    public function read(string $key): ?string
    {
        $payload = $this->client->get($this->prefix . $key);

        return is_string($payload) ? $payload : null;
    }

    public function write(string $key, string $payload, int $ttl): void
    {
        $this->client->set($this->prefix . $key, $payload, 'EX', $ttl);
    }

    public function touch(string $key, int $ttl): void
    {
        $this->client->expire($this->prefix . $key, $ttl);
    }

    public function delete(string $key): void
    {
        $this->client->del($this->prefix . $key);
    }
}
