<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session\Store;

use Psr\Clock\ClockInterface;

/**
 * Keeps sessions in memory for one process. Meant for tests and development.
 */
final class InMemorySessionStore implements SessionStoreInterface
{
    /** @var array<string, array{payload: string, expires: int}> */
    private array $entries = [];

    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function read(string $key): ?string
    {
        return $this->live($key)['payload'] ?? null;
    }

    public function write(string $key, string $payload, int $ttl): void
    {
        $this->entries[$key] = ['payload' => $payload, 'expires' => $this->now() + $ttl];
    }

    public function touch(string $key, int $ttl): void
    {
        if (null !== $this->live($key)) {
            $this->entries[$key]['expires'] = $this->now() + $ttl;
        }
    }

    public function delete(string $key): void
    {
        unset($this->entries[$key]);
    }

    /**
     * @return array{payload: string, expires: int}|null
     */
    private function live(string $key): ?array
    {
        $entry = $this->entries[$key] ?? null;
        if (null !== $entry && $entry['expires'] <= $this->now()) {
            unset($this->entries[$key]);
            return null;
        }

        return $entry;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
