<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use MartCode\AdvancedSearch\SavedSearch\SavedSearch;
use MartCode\AdvancedSearch\SavedSearch\SavedSearchStoreInterface;
use MartCode\AdvancedSearch\State\SearchStateStoreInterface;
use MartCode\AdvancedSearch\State\ViewerProviderInterface;

/**
 * Turns "the search I am looking at" into one that is kept.
 *
 * The token is REUSED rather than minted fresh, which gives the feature its
 * whole story: pressing save makes the URL already in the address bar
 * permanent. The session entry behind it expires as it always did; the kept
 * row outlives it, and the lookup order - session first, then kept - means the
 * same link keeps working afterwards without anything being copied about.
 */
final class SavedSearchWriter
{
    public function __construct(
        private readonly SearchStateStoreInterface $state,
        /*
         * Null when saved searches are switched off: the bundle then removes its
         * table store and the container passes null here (nullOnInvalid). Typed
         * nullable so that the container stays valid (lint:container) and the
         * endpoints can answer "not available" instead of failing on a null.
         */
        private readonly ?SavedSearchStoreInterface $saved,
        private readonly ?ViewerProviderInterface $viewer = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->saved !== null;
    }

    /**
     * @return SavedSearch|null null when the token holds nothing to keep, or saved searches are off
     */
    public function keep(
        string $schemaId,
        string $scope,
        string $token,
        string $title,
        string $type = SavedSearch::SEARCH,
    ): ?SavedSearch {
        if ($this->saved === null) {
            return null;
        }

        $criteria = $this->state->load($schemaId, $token)
            ?? $this->saved->find($schemaId, $token)?->criteria;

        if ($criteria === null) {
            return null;
        }

        $search = new SavedSearch(
            token: $token,
            schemaId: $schemaId,
            scope: $scope,
            title: $title,
            criteria: $criteria,
            type: $type,
            ownerId: $this->viewer?->currentViewer(),
        );

        $this->saved->save($search);

        return $search;
    }

    public function forget(string $schemaId, string $token): bool
    {
        return $this->saved?->delete($schemaId, $token, $this->viewer?->currentViewer()) ?? false;
    }
}
