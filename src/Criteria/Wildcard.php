<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Criteria;

/**
 * Escapes the characters LIKE treats as wildcards.
 *
 * Without this a user searching for "100%" matches everything, and one
 * searching for "a_b" matches "axb". Not a security control — values are bound
 * parameters either way — but a correctness one, and the kind of bug that
 * survives for years because it only shows on certain inputs.
 */
final class Wildcard
{
    /**
     * Deliberately NOT a backslash.
     *
     * `ESCAPE '\'` is an unterminated string literal on MySQL, where the
     * backslash escapes the closing quote. SQLite accepts it, so a test suite
     * running on SQLite reports success while the real database rejects the
     * query. That happened; this is the fix.
     *
     * An exclamation mark needs no escaping in a string literal on any
     * platform, so the emitted SQL is the same everywhere.
     */
    public const ESCAPE_CHARACTER = '!';

    public static function escape(string $value): string
    {
        // The escape character first, or escaping the others would produce
        // sequences this pass then escapes again.
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    public static function contains(string $value): string
    {
        return '%' . self::escape($value) . '%';
    }

    public static function startsWith(string $value): string
    {
        return self::escape($value) . '%';
    }

    public static function endsWith(string $value): string
    {
        return '%' . self::escape($value);
    }
}
