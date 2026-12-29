<?php

declare(strict_types=1);

namespace ForestCityLabs\Framework\Tests\Session;

use DateTimeImmutable;
use ForestCityLabs\Framework\Session\Session;
use GuzzleHttp\Psr7\ServerRequest;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Session::class)]
#[Group('session')]
class SessionTest extends TestCase
{
    #[Test]
    public function storesAndReadsValues(): void
    {
        $session = new Session(['test' => 'value']);

        $this->assertTrue($session->hasValue('test'));
        $this->assertFalse($session->hasValue('other'));
        $this->assertSame('value', $session->getValue('test'));
        $this->assertSame('fallback', $session->getValue('other', 'fallback'));
        $this->assertFalse($session->isEmpty());
        $this->assertFalse($session->isDirty());

        $this->assertSame('value', $session->removeValue('test'));
        $this->assertTrue($session->isEmpty());
        $this->assertTrue($session->isDirty());
    }

    #[Test]
    public function settingTheSameValueIsNotAChange(): void
    {
        $session = new Session(['count' => 1]);
        $session->setValue('count', 1);

        $this->assertFalse($session->isDirty());

        $session->setValue('count', 2);
        $this->assertTrue($session->isDirty());
    }

    #[Test]
    public function removingAMissingValueIsNotAChange(): void
    {
        $session = new Session();

        $this->assertNull($session->removeValue('missing'));
        $this->assertFalse($session->isDirty());
    }

    #[Test]
    public function pullReadsAndRemoves(): void
    {
        $session = new Session(['challenge' => 'abc']);

        $this->assertSame('abc', $session->pullValue('challenge'));
        $this->assertFalse($session->hasValue('challenge'));
        $this->assertSame('none', $session->pullValue('challenge', 'none'));
    }

    #[Test]
    public function regenerateKeepsDataAndMarksTheSessionChanged(): void
    {
        $session = new Session(['user' => 'luke']);
        $session->regenerate();

        $this->assertTrue($session->isRegenerationRequested());
        $this->assertTrue($session->isDirty());
        $this->assertSame(['user' => 'luke'], $session->getData());
    }

    #[Test]
    public function invalidateClearsDataAndRequestsANewId(): void
    {
        $session = new Session(['user' => 'luke']);
        $session->invalidate();

        $this->assertTrue($session->isEmpty());
        $this->assertTrue($session->isRegenerationRequested());
    }

    #[Test]
    public function acceptsNestedJsonCompatibleValues(): void
    {
        $session = new Session();
        $session->setValue('nested', ['a' => [1, 2.5, true, null, 'x']]);

        $this->assertSame(['a' => [1, 2.5, true, null, 'x']], $session->getValue('nested'));
    }

    public static function unstorableValues(): iterable
    {
        yield 'object' => [new stdClass()];
        yield 'nested object' => [['ok' => 1, 'bad' => [new stdClass()]]];
        yield 'closure' => [fn () => null];
        yield 'infinity' => [INF];
        yield 'not a number' => [NAN];
        yield 'invalid utf-8' => ["\xB1\x31"];
    }

    #[Test]
    #[DataProvider('unstorableValues')]
    public function rejectsValuesThatJsonCannotStore(mixed $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Session())->setValue('key', $value);
    }

    #[Test]
    public function exposesItsCreationTime(): void
    {
        $createdAt = new DateTimeImmutable('2026-01-01');

        $this->assertSame($createdAt, (new Session([], $createdAt))->getCreatedAt());
        $this->assertNull((new Session())->getCreatedAt());
    }

    #[Test]
    public function readsFromTheRequest(): void
    {
        $session = new Session();
        $request = (new ServerRequest('GET', '/'))->withAttribute(Session::ATTRIBUTE, $session);

        $this->assertSame($session, Session::fromRequest($request));
        $this->assertNull(Session::fromRequest(new ServerRequest('GET', '/')));
    }
}
