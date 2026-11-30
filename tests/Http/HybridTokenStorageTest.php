<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Http;

use MartCode\AdvancedSearch\Http\HybridTokenStorage;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\Exception\TokenNotFoundException;

/**
 * Half the applications this will be installed into are half legacy: something
 * calls session_start() during bootstrap, and Symfony's own storage then
 * refuses with "already started by PHP" - a 500 on a page that was only trying
 * to render a filter panel.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class HybridTokenStorageTest extends TestCase
{
    private RequestStack $stack;

    protected function setUp(): void
    {
        $this->stack = new RequestStack();
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $this->stack->push($request);
    }

    private function storage(): HybridTokenStorage
    {
        return new HybridTokenStorage($this->stack);
    }

    public function testRoundTripThroughTheSymfonySession(): void
    {
        $storage = $this->storage();
        $storage->setToken('mas', 'abc');

        self::assertTrue($storage->hasToken('mas'));
        self::assertSame('abc', $storage->getToken('mas'));
    }

    public function testMissingTokenThrowsTheExpectedException(): void
    {
        $this->expectException(TokenNotFoundException::class);

        $this->storage()->getToken('yok');
    }

    public function testRemoveGivesBackWhatItRemoved(): void
    {
        $storage = $this->storage();
        $storage->setToken('mas', 'abc');

        self::assertSame('abc', $storage->removeToken('mas'));
        self::assertFalse($storage->hasToken('mas'));
    }

    public function testWithoutAnySessionItDropsTheTokenInsteadOfThrowing(): void
    {
        // A console command, or a test. There is nobody to protect, and
        // throwing would take down whatever was merely rendering.
        $storage = new HybridTokenStorage(new RequestStack());
        $storage->setToken('mas', 'abc');

        self::assertFalse($storage->hasToken('mas'));
    }
}
