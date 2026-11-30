<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query\Text;

/**
 * Reduces a phone number to the digits that identify it.
 *
 * The same number is stored as 0532 123 45 67, +90 532 123 45 67 and
 * 5321234567 across a decade of data entry. Comparing what was typed against
 * what was stored only works if both are reduced the same way, so a search
 * matches on the trailing significant digits.
 */
final class PhoneNormalizer
{
    private const SIGNIFICANT_DIGITS = 10;

    public static function digits(string $value): string
    {
        return preg_replace('/\D+/', '', $value) ?? '';
    }

    /**
     * The trailing digits worth comparing: country code and trunk prefix
     * dropped, because whether they were typed says nothing about the number.
     */
    public static function significant(string $value): string
    {
        $digits = self::digits($value);

        return \strlen($digits) > self::SIGNIFICANT_DIGITS
            ? substr($digits, -self::SIGNIFICANT_DIGITS)
            : $digits;
    }
}
