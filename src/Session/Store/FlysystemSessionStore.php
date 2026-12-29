<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session\Store;

use InvalidArgumentException;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use Psr\Clock\ClockInterface;

/**
 * Keeps one file per session: the expiry time on the first line, then the payload.
 *
 * Files are spread over subdirectories named after the first two characters
 * of the key. Keep the directory private: it must not be web-readable.
 */
final class FlysystemSessionStore implements PrunableSessionStoreInterface
{
    private const KEY_PATTERN = '/^[A-Za-z0-9_-]{3,}$/';

    public function __construct(
        private FilesystemOperator $filesystem,
        private ClockInterface $clock,
        private string $directory = 'sessions',
    ) {
    }

    public function read(string $key): ?string
    {
        return $this->live($this->path($key))['payload'] ?? null;
    }

    public function write(string $key, string $payload, int $ttl): void
    {
        $this->filesystem->write($this->path($key), ($this->now() + $ttl) . "\n" . $payload);
    }

    public function touch(string $key, int $ttl): void
    {
        $payload = $this->read($key);
        if (null !== $payload) {
            $this->write($key, $payload, $ttl);
        }
    }

    public function delete(string $key): void
    {
        $this->filesystem->delete($this->path($key));
    }

    public function prune(): int
    {
        $pruned = 0;
        foreach ($this->filesystem->listContents($this->directory, true) as $item) {
            if ($item instanceof FileAttributes && null === $this->live($item->path())) {
                $pruned++;
            }
        }

        return $pruned;
    }

    /**
     * Read the file at $path, deleting it if it is expired or malformed.
     *
     * @return array{payload: string}|null
     */
    private function live(string $path): ?array
    {
        try {
            $contents = $this->filesystem->read($path);
        } catch (FilesystemException) {
            return null;
        }

        $parts = explode("\n", $contents, 2);
        if (2 !== count($parts) || !ctype_digit($parts[0]) || (int) $parts[0] <= $this->now()) {
            $this->filesystem->delete($path);
            return null;
        }

        return ['payload' => $parts[1]];
    }

    private function path(string $key): string
    {
        if (1 !== preg_match(self::KEY_PATTERN, $key)) {
            throw new InvalidArgumentException('Session store keys must be at least 3 URL-safe characters.');
        }

        return sprintf('%s/%s/%s', $this->directory, substr($key, 0, 2), $key);
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
