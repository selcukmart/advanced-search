<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\State;

/**
 * Keeps nothing. The criteria live in the query string and nowhere else.
 *
 * Right for a screen with two filters, where a session entry and a redirect
 * buy nothing. The trade is visible and deliberate: no token to share, and no
 * POST-redirect-GET, so the form runs on GET.
 */
final class StatelessStore implements SearchStateStoreInterface
{
    public function save(string $scope, array $criteria): string
    {
        return '';
    }

    public function load(string $scope, string $token): ?array
    {
        return null;
    }

    public function clear(string $scope): void
    {
    }
}
