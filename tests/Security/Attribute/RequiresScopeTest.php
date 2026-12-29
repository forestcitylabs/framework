<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Security\Attribute;

use ForestCityLabs\Framework\Security\Attribute\RequiresScope;
use ForestCityLabs\Framework\Security\Exception\InsufficientScopeException;
use ForestCityLabs\Framework\Security\Exception\UnauthorizedException;
use ForestCityLabs\Framework\Security\Model\AccessTokenInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionFunctionAbstract;
use stdClass;

#[CoversClass(RequiresScope::class)]
#[UsesClass(UnauthorizedException::class)]
class RequiresScopeTest extends TestCase
{
    #[Test]
    public function noAccessToken(): void
    {
        $attribute = new RequiresScope(['admin']);
        $this->expectException(UnauthorizedException::class);
        $attribute->checkRequirement(
            $this->createMock(ServerRequestInterface::class),
            [],
            $this->createMock(ReflectionFunctionAbstract::class)
        );
    }

    #[Test]
    public function invalidToken(): void
    {
        $attribute = new RequiresScope(['admin']);
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getAttribute')->with('_access_token')->willReturn(new stdClass());
        $this->expectException(UnauthorizedException::class);
        $attribute->checkRequirement(
            $request,
            [],
            $this->createMock(ReflectionFunctionAbstract::class)
        );
    }

    #[Test]
    public function tokenDoesNotHaveScope(): void
    {
        $this->expectException(InsufficientScopeException::class);
        $this->check(new RequiresScope(['admin']), ['read']);
    }

    #[Test]
    public function tokenHasEveryRequiredScope(): void
    {
        $this->expectNotToPerformAssertions();
        $this->check(new RequiresScope(['read', 'write']), ['read', 'write', 'admin']);
    }

    #[Test]
    public function tokenMissingOneOfSeveralRequiredScopes(): void
    {
        $this->expectException(InsufficientScopeException::class);
        $this->check(new RequiresScope(['read', 'write']), ['read']);
    }

    #[Test]
    public function tokenHasOneOfAlternativeScopes(): void
    {
        $this->expectNotToPerformAssertions();
        $this->check(new RequiresScope(['admin', 'write'], RequiresScope::OR), ['write']);
    }

    #[Test]
    public function tokenHasNoneOfAlternativeScopes(): void
    {
        $this->expectException(InsufficientScopeException::class);
        $this->check(new RequiresScope(['admin', 'write'], RequiresScope::OR), ['read']);
    }

    private function check(RequiresScope $attribute, array $granted): void
    {
        $token = $this->createConfiguredStub(AccessTokenInterface::class, ['getScopes' => $granted]);
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getAttribute')->willReturn($token);

        $attribute->checkRequirement($request, [], $this->createStub(ReflectionFunctionAbstract::class));
    }
}
