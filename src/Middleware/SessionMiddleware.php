<?php

declare(strict_types=1);

/*
 * This file is part of the Forest City Labs Framework package.
 * (c) Forest City Labs <https://forestcitylabs.ca/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace ForestCityLabs\Framework\Middleware;

use DateTimeImmutable;
use Dflydev\FigCookies\Cookies;
use Dflydev\FigCookies\FigResponseCookies;
use ForestCityLabs\Framework\Session\Session;
use ForestCityLabs\Framework\Session\SessionCookie;
use ForestCityLabs\Framework\Session\Store\SessionStoreInterface;
use JsonException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Loads the session named by the request's cookie and saves it after the
 * request, only when its data changed.
 *
 * Session IDs are 256 random bits, base64url encoded. Only a SHA-256 hash of
 * the ID reaches the store. An unknown, malformed or expired ID is ignored and
 * never reused: a new session always gets a new server-generated ID.
 */
final class SessionMiddleware implements MiddlewareInterface
{
    private const ID_PATTERN = '/^[A-Za-z0-9_-]{43}$/';

    /**
     * @param int $idleTimeout     Seconds without a request before the session expires.
     * @param int $absoluteTimeout Seconds from creation, or the last regeneration, before it expires.
     */
    public function __construct(
        private SessionStoreInterface $store,
        private ClockInterface $clock,
        private SessionCookie $cookie = new SessionCookie(),
        private int $idleTimeout = 1800,
        private int $absoluteTimeout = 43200,
    ) {
    }

    public function process(
        ServerRequestInterface $request,
        RequestHandlerInterface $handler
    ): ResponseInterface {
        $now = $this->clock->now();
        $cookie = Cookies::fromRequest($request)->get($this->cookie->getName());
        $id = $cookie?->getValue();
        $session = null;

        if (null !== $id && 1 === preg_match(self::ID_PATTERN, $id)) {
            $session = $this->load($id, $now);
        }

        if (null === $session) {
            $id = null;
            $session = new Session([], $now);
        }

        $response = $handler->handle($request->withAttribute(Session::ATTRIBUTE, $session));

        if (!$session->isDirty()) {
            return $response;
        }

        // An emptied session is destroyed and its cookie removed.
        if ($session->isEmpty()) {
            if (null !== $id) {
                $this->store->delete($this->key($id));
            }
            if (null !== $cookie) {
                $response = FigResponseCookies::set($response, $this->cookie->expire());
                $response = $response->withHeader('cache-control', 'no-store');
            }
            return $response;
        }

        // An existing session keeps its ID unless regeneration was requested.
        if (null !== $id && !$session->isRegenerationRequested()) {
            $this->save($id, $session->getData(), $session->getCreatedAt() ?? $now, $now);
            return $response;
        }

        if (null !== $id) {
            $this->store->delete($this->key($id));
        }

        $createdAt = $session->isRegenerationRequested() ? $now : ($session->getCreatedAt() ?? $now);
        $newId = $this->generateId();
        $this->save($newId, $session->getData(), $createdAt, $now);

        return FigResponseCookies::set($response, $this->cookie->create($newId))
            ->withHeader('cache-control', 'no-store');
    }

    private function load(string $id, DateTimeImmutable $now): ?Session
    {
        $key = $this->key($id);
        $payload = $this->store->read($key);
        if (null === $payload) {
            return null;
        }

        try {
            $envelope = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->store->delete($key);
            return null;
        }

        if (!is_array($envelope) || !is_int($envelope['created'] ?? null) || !is_array($envelope['data'] ?? null)) {
            $this->store->delete($key);
            return null;
        }

        $createdAt = $now->setTimestamp($envelope['created']);
        $remaining = $this->remaining($createdAt, $now);
        if ($remaining <= 0) {
            $this->store->delete($key);
            return null;
        }

        $this->store->touch($key, min($this->idleTimeout, $remaining));

        return new Session($envelope['data'], $createdAt);
    }

    private function save(string $id, array $data, DateTimeImmutable $createdAt, DateTimeImmutable $now): void
    {
        $payload = json_encode(
            ['created' => $createdAt->getTimestamp(), 'data' => $data],
            JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION,
        );

        $ttl = min($this->idleTimeout, $this->remaining($createdAt, $now));
        $this->store->write($this->key($id), $payload, max(1, $ttl));
    }

    private function remaining(DateTimeImmutable $createdAt, DateTimeImmutable $now): int
    {
        return $createdAt->getTimestamp() + $this->absoluteTimeout - $now->getTimestamp();
    }

    private function key(string $id): string
    {
        return hash('sha256', $id);
    }

    private function generateId(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
