<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

/**
 * A schema is wrong: unknown type, unknown option, a field needing a join that
 * was never declared, a cycle between joins.
 *
 * Always thrown at build time, never swallowed. The engine this bundle
 * replaces skipped a field it could not resolve and rendered the screen
 * without it; the omission survived for years because nothing complained.
 */
final class InvalidSchemaException extends \LogicException implements SearchException
{
    public static function unknownType(string $field, string $type): self
    {
        return new self(sprintf(
            'Field "%s" asks for search type "%s", which is not registered. '
            . 'Register it as a service tagged martcode_advanced_search.type.',
            $field,
            $type
        ));
    }

    public static function unknownJoin(string $field, string $join): self
    {
        return new self(sprintf(
            'Field "%s" needs join "%s", which the schema never declares.',
            $field,
            $join
        ));
    }

    public static function unknownDependency(string $join, string $dependsOn): self
    {
        return new self(sprintf('Join "%s" depends on "%s", which does not exist.', $join, $dependsOn));
    }

    public static function duplicateJoin(string $join): self
    {
        return new self(sprintf('Join "%s" is declared twice. Join names are the deduplication key.', $join));
    }

    public static function duplicateField(string $field): self
    {
        return new self(sprintf('Field "%s" is declared twice.', $field));
    }

    /**
     * @param list<string> $path
     */
    public static function joinCycle(array $path): self
    {
        return new self(sprintf('Joins form a cycle: %s.', implode(' -> ', $path)));
    }

    public static function noBaseTable(): self
    {
        return new self('The schema never called from(): there is no base table to search.');
    }

    /** The scope column goes into SQL as written, so it has to be a plain column name (ADR 0003). */
    public static function invalidScopeColumn(string $column): self
    {
        return new self(sprintf('Tenant scope column "%s" is not a plain column name.', $column));
    }

    public static function noFieldToBind(string $method): self
    {
        return new self(sprintf('%s() applies to the field just added, but no field has been added yet.', $method));
    }

    public static function unknownField(string $schema, string $field): self
    {
        return new self(sprintf('Schema "%s" has no field named "%s".', $schema, $field));
    }
}
