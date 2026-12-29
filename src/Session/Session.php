<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Session;

use DateTimeImmutable;
use InvalidArgumentException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * The data attached to one browser session.
 *
 * Values are limited to JSON-compatible types (null, bool, int, finite float,
 * string and arrays of these) so stored data can never create objects.
 */
final class Session
{
    public const ATTRIBUTE = '_session';

    private bool $dirty = false;
    private bool $regenerate = false;

    public function __construct(
        private array $data = [],
        private ?DateTimeImmutable $createdAt = null,
    ) {
        self::assertStorable($data, 'data');
    }

    public function hasValue(string $key): bool
    {
        return array_key_exists($key, $this->data);
    }

    public function getValue(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function setValue(string $key, mixed $value): self
    {
        self::assertStorable($value, $key);

        if (!array_key_exists($key, $this->data) || $this->data[$key] !== $value) {
            $this->data[$key] = $value;
            $this->dirty = true;
        }

        return $this;
    }

    public function removeValue(string $key): mixed
    {
        if (!array_key_exists($key, $this->data)) {
            return null;
        }

        $value = $this->data[$key];
        unset($this->data[$key]);
        $this->dirty = true;

        return $value;
    }

    /**
     * Read a value and remove it in one step, for single-use values.
     */
    public function pullValue(string $key, mixed $default = null): mixed
    {
        return $this->hasValue($key) ? $this->removeValue($key) : $default;
    }

    /**
     * Issue a new session ID at the end of the request, keeping the data.
     *
     * Call this whenever privileges change, such as at sign-in. The old ID is
     * deleted from storage and the absolute lifetime starts again.
     */
    public function regenerate(): self
    {
        $this->regenerate = true;
        $this->dirty = true;

        return $this;
    }

    /**
     * Discard all data. The session is destroyed at the end of the request
     * unless new values are set, in which case it gets a new ID.
     */
    public function invalidate(): self
    {
        $this->data = [];

        return $this->regenerate();
    }

    public function isEmpty(): bool
    {
        return [] === $this->data;
    }

    public function getData(): array
    {
        return $this->data;
    }

    public function getCreatedAt(): ?DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isDirty(): bool
    {
        return $this->dirty;
    }

    public function isRegenerationRequested(): bool
    {
        return $this->regenerate;
    }

    public static function fromRequest(ServerRequestInterface $request): ?self
    {
        $session = $request->getAttribute(self::ATTRIBUTE);
        if (null === $session) {
            return null;
        }

        assert($session instanceof self);

        return $session;
    }

    private static function assertStorable(mixed $value, string $path): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                self::assertStorable($item, $path . '.' . $key);
            }
            return;
        }

        if (is_float($value) && !is_finite($value)) {
            throw new InvalidArgumentException(sprintf('Session value "%s" must be a finite number.', $path));
        }

        if (is_string($value) && 1 !== preg_match('//u', $value)) {
            throw new InvalidArgumentException(sprintf('Session value "%s" must be valid UTF-8.', $path));
        }

        if (null !== $value && !is_scalar($value)) {
            throw new InvalidArgumentException(sprintf(
                'Session value "%s" must be JSON-compatible, %s given.',
                $path,
                get_debug_type($value),
            ));
        }
    }
}
