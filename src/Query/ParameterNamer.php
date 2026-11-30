<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

/**
 * Produces parameter names.
 *
 * Prefixed and counted, never derived from a field or a value. A name built
 * from input is a name an attacker chooses, and a name built from a field
 * collides the moment one field contributes two bounds.
 */
final class ParameterNamer
{
    private int $next = 0;

    public function __construct(private readonly string $prefix = 'mas')
    {
    }

    public function next(): string
    {
        return $this->prefix . '_' . $this->next++;
    }
}
