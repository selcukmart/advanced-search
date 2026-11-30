<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Tests\Criteria;

use MartCode\AdvancedSearch\Criteria\Wildcard;
use PHPUnit\Framework\TestCase;

/**
 * Not a security control — values are bound parameters either way — but a
 * correctness one. Unescaped, a search for "100%" matches every row, and the
 * bug survives for years because it only shows on certain inputs.
 */
final class WildcardTest extends TestCase
{
    public function testPercentIsEscaped(): void
    {
        self::assertSame('%100!%%', Wildcard::contains('100%'));
    }

    public function testUnderscoreIsEscaped(): void
    {
        // Unescaped, "a_b" also matches "axb".
        self::assertSame('%a!_b%', Wildcard::contains('a_b'));
    }

    public function testBackslashIsLeftAloneNow(): void
    {
        // The escape character is '!', so a backslash is ordinary text.
        self::assertSame('%a\\b%', Wildcard::contains('a\\b'));
    }

    public function testTheEscapeCharacterItselfIsEscaped(): void
    {
        self::assertSame('%3!!%', Wildcard::contains('3!'));
    }

    public function testEscapeCharacterIsSafeInsideAStringLiteral(): void
    {
        // ESCAPE '\\' is an unterminated literal on MySQL while SQLite
        // accepts it, so a SQLite-only suite passes and production fails.
        self::assertNotSame('\\', Wildcard::ESCAPE_CHARACTER);
    }

    public function testOrdinaryTextIsUntouched(): void
    {
        self::assertSame('%ahmet yılmaz%', Wildcard::contains('ahmet yılmaz'));
    }

    public function testAnchoredForms(): void
    {
        self::assertSame('ahmet%', Wildcard::startsWith('ahmet'));
        self::assertSame('%ahmet', Wildcard::endsWith('ahmet'));
    }

    public function testTurkishCharactersSurviveByteWise(): void
    {
        // addcslashes works on bytes; a multi-byte character must not be
        // mangled into an escape sequence.
        self::assertSame('%şğüıöç%', Wildcard::contains('şğüıöç'));
    }
}
