<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\SavedSearch;

/**
 * Where kept searches live.
 *
 * An interface rather than a table, because the first application to install
 * this already had thirteen years of saved searches in a table of its own
 * shape. Forcing it onto a new table would have meant two stores, two menus
 * and one of them quietly going stale - the exact debt this was meant to
 * avoid. It implements this against what it already has.
 */
interface SavedSearchStoreInterface
{
    public function save(SavedSearch $search): void;

    public function find(string $schemaId, string $token): ?SavedSearch;

    /**
     * Everything on one screen of one type that this viewer may see.
     *
     * @return list<SavedSearch>
     */
    public function listFor(string $schemaId, string $scope, string $type, ?string $viewer): array;

    /**
     * @return bool false when it was not there, or not this viewer's to remove
     */
    public function delete(string $schemaId, string $token, ?string $viewer): bool;
}
