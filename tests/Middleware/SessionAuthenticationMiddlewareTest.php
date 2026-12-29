<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Middleware;

use DateTimeImmutable;
use ForestCityLabs\Framework\Middleware\AbstractAuthenticationMiddleware;
use ForestCityLabs\Framework\Middleware\SessionAuthenticationMiddleware;
use ForestCityLabs\Framework\Security\Manager\AccessTokenManagerInterface;
use ForestCityLabs\Framework\Security\Model\AccessTokenInterface;
use ForestCityLabs\Framework\Session\Session;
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

#[CoversClass(SessionAuthenticationMiddleware::class)]
#[CoversClass(AbstractAuthenticationMiddleware::class)]
#[UsesClass(Session::class)]
#[Group('authorization')]
#[Group('middleware')]
#[Group('session')]
class SessionAuthenticationMiddlewareTest extends TestCase
{
    #[Test]
    public function attachesTheTokenNamedInTheSession(): void
    {
        $token = $this->createConfiguredStub(AccessTokenInterface::class, [
            'getExpiresAt' => new DateTimeImmutable('+1 hour'),
            'isActive' => true,
        ]);
        $manager = $this->createMock(AccessTokenManagerInterface::class);
        $manager->expects($this->once())->method('findAccessToken')->with('abc')->willReturn($token);

        $this->assertSame($token, $this->process($manager, new Session(['_access_token' => 'abc'])));
    }

    #[Test]
    public function revokedTokenIsNotAttached(): void
    {
        $manager = $this->createConfiguredStub(AccessTokenManagerInterface::class, ['findAccessToken' => null]);

        $this->assertNull($this->process($manager, new Session(['_access_token' => 'abc'])));
    }

    #[Test]
    public function sessionWithoutATokenIsAnonymous(): void
    {
        $manager = $this->createMock(AccessTokenManagerInterface::class);
        $manager->expects($this->never())->method('findAccessToken');

        $this->assertNull($this->process($manager, new Session()));
        $this->assertNull($this->process($manager, null));
    }

    private function process(AccessTokenManagerInterface $manager, ?Session $session): ?AccessTokenInterface
    {
        $request = new ServerRequest('GET', '/');
        if (null !== $session) {
            $request = $request->withAttribute(Session::ATTRIBUTE, $session);
        }

        $handler = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $request = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->request = $request;
                return new Response();
            }
        };

        (new SessionAuthenticationMiddleware($manager))->process($request, $handler);

        return $handler->request->getAttribute('_access_token');
    }
}
