<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\State;

/**
 * Keeps a search between the POST that ran it and the GET that shows it.
 *
 * What is stored is the criteria document, never generated SQL. The table this
 * replaces held four session buckets and raw SQL fragments, which made a saved
 * search unreadable, unmovable, and impossible to reason about after the fact.
 */
interface SearchStateStoreInterface
{
    /**
     * @param array<string, mixed> $criteria the serialised criteria document
     *
     * @return string the token to put in the URL, or '' when this store keeps nothing
     */
    public function save(string $scope, array $criteria): string;

    /**
     * @return array<string, mixed>|null null when unknown, expired, or belonging to someone else
     */
    public function load(string $scope, string $token): ?array;

    public function clear(string $scope): void;
}
