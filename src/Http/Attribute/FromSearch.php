<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http\Attribute;

/**
 * Declares which schema a controller argument should be built from:
 *
 *     public function index(#[FromSearch(DuplicateSearchSchema::class)] Search $search)
 *
 * The schema is named in the signature, never derived from input.
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class FromSearch
{
    public function __construct(public readonly string $schema)
    {
    }
}
