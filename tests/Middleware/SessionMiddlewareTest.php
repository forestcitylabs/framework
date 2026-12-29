<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Middleware;

use Closure;
use Dflydev\FigCookies\FigResponseCookies;
use Dflydev\FigCookies\SetCookie;
use ForestCityLabs\Framework\Middleware\SessionMiddleware;
use ForestCityLabs\Framework\Session\Session;
use ForestCityLabs\Framework\Session\SessionCookie;
use ForestCityLabs\Framework\Session\Store\InMemorySessionStore;
use ForestCityLabs\Framework\Tests\Fixture\Clock\TestClock;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(SessionMiddleware::class)]
#[CoversClass(SessionCookie::class)]
#[UsesClass(Session::class)]
#[UsesClass(InMemorySessionStore::class)]
#[Group('middleware')]
#[Group('session')]
class SessionMiddlewareTest extends TestCase
{
    private const COOKIE = '__Host-sid';

    private TestClock $clock;
    private InMemorySessionStore $store;
    private SessionMiddleware $middleware;

    protected function setUp(): void
    {
        $this->clock = new TestClock();
        $this->store = new InMemorySessionStore($this->clock);
        $this->middleware = new SessionMiddleware(
            $this->store,
            $this->clock,
            idleTimeout: 1800,
            absoluteTimeout: 43200,
        );
    }

    #[Test]
    public function untouchedSessionSendsNoCookieAndStoresNothing(): void
    {
        $response = $this->send(null, fn () => null);

        $this->assertFalse($response->hasHeader('set-cookie'));
        $this->assertFalse($response->hasHeader('cache-control'));
    }

    #[Test]
    public function newSessionGetsARandomIdInASecureCookie(): void
    {
        $response = $this->send(null, fn (Session $s) => $s->setValue('user', 'luke'));
        $cookie = $this->setCookie($response);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $cookie->getValue());
        $this->assertSame('/', $cookie->getPath());
        $this->assertTrue($cookie->getSecure());
        $this->assertTrue($cookie->getHttpOnly());
        $this->assertSame('SameSite=Lax', $cookie->getSameSite()?->asString());
        $this->assertNull($cookie->getDomain());
        $this->assertSame(0, $cookie->getExpires());
        $this->assertSame('no-store', $response->getHeaderLine('cache-control'));
    }

    #[Test]
    public function storesJsonUnderAHashOfTheIdNeverTheIdItself(): void
    {
        $id = $this->startSession(['user' => 'luke']);

        $this->assertNull($this->store->read($id));
        $payload = $this->store->read(hash('sha256', $id));
        $this->assertSame(
            ['created' => $this->clock->now()->getTimestamp(), 'data' => ['user' => 'luke']],
            json_decode($payload, true),
        );
    }

    #[Test]
    public function existingSessionIsLoadedWithoutResendingTheCookie(): void
    {
        $id = $this->startSession(['user' => 'luke']);

        $seen = null;
        $response = $this->send($id, function (Session $s) use (&$seen) {
            $seen = $s->getValue('user');
            $s->setValue('visits', 2);
        });

        $this->assertSame('luke', $seen);
        $this->assertFalse($response->hasHeader('set-cookie'));
        $this->assertSame(2, $this->stored($id)['visits']);
    }

    #[Test]
    public function idleSessionExpires(): void
    {
        $id = $this->startSession(['user' => 'luke']);

        $this->clock->advance(1800);

        $this->assertFalse($this->readSession($id)->hasValue('user'));
    }

    #[Test]
    public function eachRequestRestartsTheIdleTimer(): void
    {
        $id = $this->startSession(['user' => 'luke']);

        for ($i = 0; $i < 4; $i++) {
            $this->clock->advance(1000);
            $this->assertTrue($this->readSession($id)->hasValue('user'));
        }
    }

    #[Test]
    public function activeSessionStillEndsAtTheAbsoluteTimeout(): void
    {
        $id = $this->startSession(['user' => 'luke']);

        // Stay active right up to the absolute limit.
        for ($elapsed = 0; $elapsed + 1500 < 43200; $elapsed += 1500) {
            $this->clock->advance(1500);
            $this->readSession($id);
        }
        $this->clock->advance(43200 - $elapsed);

        $this->assertFalse($this->readSession($id)->hasValue('user'));
        $this->assertNull($this->store->read(hash('sha256', $id)));
    }

    #[Test]
    public function regenerateIssuesANewIdKeepsTheDataAndDeletesTheOldOne(): void
    {
        $oldId = $this->startSession(['csrf' => 'token']);

        $response = $this->send($oldId, fn (Session $s) => $s->regenerate()->setValue('user', 'luke'));
        $newId = $this->setCookie($response)->getValue();

        $this->assertNotSame($oldId, $newId);
        $this->assertNull($this->store->read(hash('sha256', $oldId)));
        $this->assertSame(['csrf' => 'token', 'user' => 'luke'], $this->stored($newId));
    }

    #[Test]
    public function regenerateRestartsTheAbsoluteTimeout(): void
    {
        $id = $this->startSession(['visitor' => true]);

        // Keep the anonymous session alive for most of its absolute lifetime.
        for ($elapsed = 0; $elapsed < 42000; $elapsed += 1500) {
            $this->clock->advance(1500);
            $this->readSession($id);
        }

        $id = $this->setCookie($this->send($id, fn (Session $s) => $s->regenerate()))->getValue();
        $this->clock->advance(1500);

        $this->assertTrue($this->readSession($id)->hasValue('visitor'));
        $this->assertSame(
            $this->clock->now()->getTimestamp() - 1500,
            $this->readSession($id)->getCreatedAt()->getTimestamp(),
        );
    }

    #[Test]
    public function plantedIdIsNeverAdopted(): void
    {
        $planted = str_repeat('a', 43);

        $response = $this->send($planted, fn (Session $s) => $s->setValue('user', 'luke'));
        $issued = $this->setCookie($response)->getValue();

        $this->assertNotSame($planted, $issued);
        $this->assertNull($this->store->read(hash('sha256', $planted)));
    }

    #[Test]
    public function malformedCookieStartsAFreshSession(): void
    {
        $seen = null;
        $this->send("../../etc/passwd", function (Session $s) use (&$seen) {
            $seen = $s;
        });

        $this->assertTrue($seen->isEmpty());
    }

    #[Test]
    public function corruptStoredDataStartsAFreshSessionAndIsDeleted(): void
    {
        $id = $this->startSession(['user' => 'luke']);
        $key = hash('sha256', $id);

        foreach (['not json', '{"data":{}}', '{"created":"x","data":{}}', 'O:8:"stdClass":0:{}'] as $payload) {
            $this->store->write($key, $payload, 60);

            $this->assertTrue($this->readSession($id)->isEmpty());
            $this->assertNull($this->store->read($key));
        }
    }

    #[Test]
    public function emptyingTheSessionDestroysItAndExpiresTheCookieWithTheSameAttributes(): void
    {
        $id = $this->startSession(['user' => 'luke']);

        $response = $this->send($id, fn (Session $s) => $s->invalidate());
        $cookie = $this->setCookie($response);

        $this->assertNull($this->store->read(hash('sha256', $id)));
        $this->assertSame('', $cookie->getValue() ?? '');
        $this->assertLessThan(time(), $cookie->getExpires());
        $this->assertSame('/', $cookie->getPath());
        $this->assertTrue($cookie->getSecure());
        $this->assertSame('no-store', $response->getHeaderLine('cache-control'));
    }

    #[Test]
    public function invalidateThenSetStartsANewSession(): void
    {
        $oldId = $this->startSession(['user' => 'luke']);

        $response = $this->send($oldId, fn (Session $s) => $s->invalidate()->setValue('flash', 'Signed out'));
        $newId = $this->setCookie($response)->getValue();

        $this->assertNotSame($oldId, $newId);
        $this->assertNull($this->store->read(hash('sha256', $oldId)));
        $this->assertSame(['flash' => 'Signed out'], $this->stored($newId));
    }

    #[Test]
    public function insecureCookieDropsTheHostPrefixForLocalDevelopment(): void
    {
        $middleware = new SessionMiddleware($this->store, $this->clock, new SessionCookie(secure: false));
        $handler = $this->handler(fn (Session $s) => $s->setValue('user', 'luke'));

        $cookie = FigResponseCookies::get($middleware->process(new ServerRequest('GET', '/'), $handler), 'sid');

        $this->assertNotNull($cookie->getValue());
        $this->assertFalse($cookie->getSecure());
    }

    private function startSession(array $data): string
    {
        $response = $this->send(null, function (Session $s) use ($data) {
            foreach ($data as $key => $value) {
                $s->setValue($key, $value);
            }
        });

        return $this->setCookie($response)->getValue();
    }

    private function readSession(string $id): Session
    {
        $seen = null;
        $this->send($id, function (Session $s) use (&$seen) {
            $seen = $s;
        });

        return $seen;
    }

    private function stored(string $id): array
    {
        return json_decode($this->store->read(hash('sha256', $id)), true)['data'];
    }

    private function send(?string $id, Closure $callback): ResponseInterface
    {
        $request = new ServerRequest('GET', 'https://example.com/account/sign-out');
        if (null !== $id) {
            $request = $request->withHeader('cookie', self::COOKIE . "=" . $id);
        }

        return $this->middleware->process($request, $this->handler($callback));
    }

    private function handler(Closure $callback): RequestHandlerInterface
    {
        return new class ($callback) implements RequestHandlerInterface {
            public function __construct(private Closure $callback)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                ($this->callback)(Session::fromRequest($request));
                return new Response();
            }
        };
    }

    private function setCookie(ResponseInterface $response): SetCookie
    {
        $this->assertTrue($response->hasHeader('set-cookie'), 'Expected a Set-Cookie header.');

        return FigResponseCookies::get($response, self::COOKIE);
    }
}
