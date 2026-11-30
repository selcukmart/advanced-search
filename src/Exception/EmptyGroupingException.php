<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

/**
 * Grouping was asked for, but nothing groupable survived the schema.
 *
 * Answering with a bare count over everything would look like a result and be
 * the answer to a question nobody asked, so this stops instead. It normally
 * means a field name arrived that the schema does not declare as groupable -
 * a stale saved search, or a renamed field.
 */
final class EmptyGroupingException extends \RuntimeException implements SearchException
{
    public static function forSchema(string $schemaId): self
    {
        return new self(sprintf(
            'Grouping was requested on schema "%s" but none of the requested fields are groupable.',
            $schemaId
        ));
    }
}
