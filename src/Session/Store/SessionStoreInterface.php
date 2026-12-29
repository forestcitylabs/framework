<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session\Store;

/**
 * Storage for session payloads.
 *
 * Keys are hashes of session IDs, never the IDs themselves, and payloads are
 * opaque strings. Every entry has a time to live; an expired entry must read
 * as missing.
 */
interface SessionStoreInterface
{
    /**
     * Return the payload stored under the key, or null if it is missing or expired.
     */
    public function read(string $key): ?string;

    /**
     * Store the payload under the key, replacing any existing one, for $ttl seconds.
     */
    public function write(string $key, string $payload, int $ttl): void;

    /**
     * Reset the time to live of an existing entry to $ttl seconds.
     */
    public function touch(string $key, int $ttl): void;

    /**
     * Remove the entry if it exists.
     */
    public function delete(string $key): void;
}
