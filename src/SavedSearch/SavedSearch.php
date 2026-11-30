<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\SavedSearch;

/**
 * A search someone kept.
 *
 * The criteria are the same normalised array the state store persists: field
 * names and values, readable, no SQL. That is what makes a saved search
 * survive a schema whose columns move, and what makes the stored row
 * inspectable by a human wondering what a profile actually does.
 */
final class SavedSearch
{
    public const SEARCH = 'search';
    public const GROUPING = 'grouping';

    /**
     * @param array<string, mixed> $criteria
     */
    public function __construct(
        /** Identifies the saved search in a link, exactly like a state token. */
        public readonly string $token,
        public readonly string $schemaId,
        /** The screen it was saved on; see ViewFactory::scope(). */
        public readonly string $scope,
        public readonly string $title,
        public readonly array $criteria,
        public readonly string $type = self::SEARCH,
        /** Null where the application has no user concept. */
        public readonly ?string $ownerId = null,
        /** Lower sorts first; ties fall back to title. */
        public readonly int $position = 5000,
        public readonly ?\DateTimeImmutable $createdAt = null,
    ) {
    }

    public function isGrouping(): bool
    {
        return $this->type === self::GROUPING;
    }

    /**
     * Whoever saved it, or anyone when it has no owner.
     */
    public function belongsTo(?string $viewer): bool
    {
        return $this->ownerId === null || $this->ownerId === $viewer;
    }
}
