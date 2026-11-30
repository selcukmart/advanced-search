<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\State;

use MartCode\AdvancedSearch\Exception\TenantNotResolvedException;
use MartCode\AdvancedSearch\State\SessionStore;
use MartCode\AdvancedSearch\State\TokenGenerator;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class SessionStoreTest extends TestCase
{
    private Session $session;

    protected function setUp(): void
    {
        $this->session = new Session(new MockArraySessionStorage());
    }

    private function stack(): RequestStack
    {
        $request = new Request();
        $request->setSession($this->session);

        $stack = new RequestStack();
        $stack->push($request);

        return $stack;
    }

    private function store(int $ttl = 3600, int|string|null $tenant = null, ?\Closure $clock = null, bool $tenantEnabled = false): SessionStore
    {
        $provider = new class($tenant) implements TenantProviderInterface {
            public function __construct(private readonly int|string|null $tenant)
            {
            }

            public function getTenantId(): int|string|null
            {
                return $this->tenant;
            }
        };

        return new SessionStore($this->stack(), new TokenGenerator(), $ttl, $provider, $clock, $tenantEnabled);
    }

    public function testTokenLooksLikeTheOnesOperatorsAlreadyHave(): void
    {
        // ?search_query=2dcc5539fe71ed47176c655815e055e1
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $this->store()->save('s', []));
    }

    public function testCriteriaSurviveTheRoundTrip(): void
    {
        $store = $this->store();
        $criteria = ['filters' => [['field' => 'ad', 'predicate' => 'contains', 'value' => 'ahmet']]];

        self::assertSame($criteria, $store->load('s', $store->save('s', $criteria)));
    }

    public function testUnknownTokenIsNotAnError(): void
    {
        // A stale bookmark must open the page unfiltered, not break it.
        self::assertNull($this->store()->load('s', 'yok'));
        self::assertNull($this->store()->load('s', ''));
    }

    public function testExpiredEntryIsGone(): void
    {
        $now = 1_000_000;
        $token = $this->store(ttl: 60, clock: static fn (): int => $now)->save('s', ['filters' => []]);

        $later = $this->store(ttl: 60, clock: static fn (): int => $now + 61);

        self::assertNull($later->load('s', $token));
    }

    public function testEntryWithinItsTtlSurvives(): void
    {
        $now = 1_000_000;
        $token = $this->store(ttl: 60, clock: static fn (): int => $now)->save('s', ['filters' => []]);

        $later = $this->store(ttl: 60, clock: static fn (): int => $now + 59);

        self::assertNotNull($later->load('s', $token));
    }

    public function testAnotherTenantCannotOpenTheSameToken(): void
    {
        // The tenant is part of the key, so a foreign token is simply not
        // found rather than being found and filtered afterwards.
        $token = $this->store(tenant: 1)->save('s', ['filters' => []]);

        self::assertNull($this->store(tenant: 2)->load('s', $token));
        self::assertNotNull($this->store(tenant: 1)->load('s', $token));
    }

    public function testTwoScreensDoNotShareABucket(): void
    {
        $store = $this->store();
        $token = $store->save('ogrenciler', ['filters' => []]);

        self::assertNull($store->load('urunler', $token));
    }

    public function testClearRemovesOnlyItsOwnScope(): void
    {
        $store = $this->store();
        $mine = $store->save('ogrenciler', ['filters' => []]);
        $other = $store->save('urunler', ['filters' => []]);

        $store->clear('ogrenciler');

        self::assertNull($store->load('ogrenciler', $mine));
        self::assertNotNull($store->load('urunler', $other));
    }

    public function testTheSuperglobalIsNeverTouched(): void
    {
        // The engine being replaced reached straight for $_SESSION, which is
        // why none of its state handling could be tested.
        unset($_SESSION);

        $this->store()->save('s', ['filters' => []]);

        self::assertArrayNotHasKey('_SESSION', $GLOBALS);
    }

    public function testEnabledIsolationWithoutATenantRefusesToStore(): void
    {
        // Falling back to the shared "single" key here would let one tenant's
        // token open another tenant's criteria.
        $this->expectException(TenantNotResolvedException::class);

        $this->store(tenant: null, tenantEnabled: true)->save('s', ['q' => 'x']);
    }

    public function testEnabledIsolationWithATenantWorks(): void
    {
        $store = $this->store(tenant: 7, tenantEnabled: true);
        $token = $store->save('s', ['q' => 'x']);

        self::assertSame(['q' => 'x'], $store->load('s', $token));
    }

    public function testSingleTenantApplicationKeepsOneSharedNamespace(): void
    {
        // Isolation off and no tenant: the behaviour single-tenant hosts rely on.
        $store = $this->store(tenant: null, tenantEnabled: false);
        $token = $store->save('s', ['q' => 'x']);

        self::assertSame(['q' => 'x'], $store->load('s', $token));
    }
}
