<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Refuses everything. Not the default any more - {@see CsrfWriteGuard} is,
 * because the bundle can now protect itself without asking the host for
 * anything.
 *
 * Still here for an application that wants the endpoints imported but shut:
 * a read-only deployment, or one migrating its saved searches.
 */
final class DenyAllWriteGuard implements WriteGuardInterface
{
    public function allows(Request $request): bool
    {
        return false;
    }
}
