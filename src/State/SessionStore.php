<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\State;

use MartCode\AdvancedSearch\Exception\TenantNotResolvedException;
use MartCode\AdvancedSearch\Tenant\TenantProviderInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Session-backed state, through Symfony's session abstraction.
 *
 * Never $_SESSION. The engine being replaced reached for the superglobal
 * directly, which is why none of its state handling could be tested and why
 * two screens could collide in the same bucket.
 *
 * The key carries the tenant and the schema, so one operator's saved search
 * cannot be opened by another company, and two screens cannot read each
 * other's filters by holding the same token.
 */
final class SessionStore implements SearchStateStoreInterface
{
    private const PREFIX = 'martcode_search';

    /** @var \Closure(): int */
    private readonly \Closure $clock;

    /**
     * @param (\Closure(): int)|null $clock injectable so expiry is testable;
     *        a store that silently never expires is the kind of thing nobody
     *        notices until a stale search reappears months later
     */
    public function __construct(
        private readonly RequestStack $requests,
        private readonly TokenGenerator $tokens = new TokenGenerator(),
        private readonly int $ttl = 3600,
        private readonly ?TenantProviderInterface $tenants = null,
        ?\Closure $clock = null,
        private readonly bool $tenantEnabled = false,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function save(string $scope, array $criteria): string
    {
        $token = $this->tokens->generate();

        $this->requests->getSession()->set($this->key($scope, $token), [
            'at' => ($this->clock)(),
            'criteria' => $criteria,
        ]);

        return $token;
    }

    public function load(string $scope, string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        $entry = $this->requests->getSession()->get($this->key($scope, $token));

        if (!\is_array($entry) || !isset($entry['at'], $entry['criteria'])) {
            return null;
        }

        if ($this->ttl > 0 && ($this->clock)() - (int)$entry['at'] > $this->ttl) {
            $this->requests->getSession()->remove($this->key($scope, $token));

            return null;
        }

        return (array)$entry['criteria'];
    }

    public function clear(string $scope): void
    {
        $session = $this->requests->getSession();
        $prefix = $this->key($scope, '');

        foreach (array_keys($session->all()) as $key) {
            if (str_starts_with((string)$key, $prefix)) {
                $session->remove((string)$key);
            }
        }
    }

    /**
     * Tenant first: a token minted for one company resolves to a different key
     * for another, so it simply is not found rather than being found and
     * filtered afterwards.
     */
    private function key(string $scope, string $token): string
    {
        $tenant = $this->tenants?->getTenantId();
        if ($tenant === null) {
            // A single-tenant application shares one namespace. With isolation
            // on, a missing tenant must not fall back to that shared key.
            if ($this->tenantEnabled) {
                throw TenantNotResolvedException::forState();
            }
            $tenant = 'single';
        }

        return self::PREFIX . '.' . $tenant . '.' . $scope . '.' . $token;
    }
}
