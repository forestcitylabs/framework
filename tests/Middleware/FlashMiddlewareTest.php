<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Middleware;

use Closure;
use ForestCityLabs\Framework\Middleware\FlashMiddleware;
use ForestCityLabs\Framework\Session\Flash;
use ForestCityLabs\Framework\Session\Session;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(FlashMiddleware::class)]
#[UsesClass(Session::class)]
#[UsesClass(Flash::class)]
#[Group('session')]
class FlashMiddlewareTest extends TestCase
{
    #[Test]
    public function requiresASession(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Session middleware is required for flash middlewares.');

        (new FlashMiddleware())->process(new ServerRequest('GET', '/'), $this->handler(fn () => null));
    }

    #[Test]
    public function unreadMessagesAreKeptAsPlainArrays(): void
    {
        $session = new Session();

        $this->process($session, fn (Flash $f) => $f->addFlash('success', 'Saved'));

        $this->assertSame(['success' => ['Saved']], $session->getValue('_flash'));
    }

    #[Test]
    public function readMessagesAreRemoved(): void
    {
        $session = new Session(['_flash' => ['success' => ['Saved']]]);

        $read = null;
        $this->process($session, function (Flash $f) use (&$read) {
            $read = $f->getAll();
        });

        $this->assertSame(['success' => ['Saved']], $read);
        $this->assertFalse($session->hasValue('_flash'));
    }

    #[Test]
    public function noMessagesLeavesTheSessionUnchanged(): void
    {
        $session = new Session();

        $this->process($session, fn () => null);

        $this->assertFalse($session->isDirty());
    }

    private function process(Session $session, Closure $callback): void
    {
        $request = (new ServerRequest('GET', '/'))->withAttribute(Session::ATTRIBUTE, $session);
        (new FlashMiddleware())->process($request, $this->handler($callback));
    }

    private function handler(Closure $callback): RequestHandlerInterface
    {
        return new class ($callback) implements RequestHandlerInterface {
            public function __construct(private Closure $callback)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                ($this->callback)(FlashMiddleware::getFlashFromRequest($request));
                return new Response();
            }
        };
    }
}
