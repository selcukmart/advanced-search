<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query\Text;

/**
 * Turkish case and accent variants of a search term.
 *
 * Needed because an operator types "seyma" and expects to find "Şeyma", and
 * because Turkish breaks the ordinary case rules: I lowercases to ı, i
 * uppercases to İ. A plain strtolower turns "İSTANBUL" into something that
 * matches nothing.
 *
 * This is the `like` strategy: several bound parameters ORed together. A
 * column with a Turkish collation answers the same question in one comparison
 * and uses its index; that is what the `collation` strategy is for, and why
 * this one is not the only option.
 */
final class Folding
{
    private const ASCII = [
        'ş' => 's', 'Ş' => 'S',
        'ğ' => 'g', 'Ğ' => 'G',
        'ü' => 'u', 'Ü' => 'U',
        'ı' => 'i', 'İ' => 'I',
        'ö' => 'o', 'Ö' => 'O',
        'ç' => 'c', 'Ç' => 'C',
    ];

    /**
     * @return list<string> the term plus its variants, deduplicated, original first
     */
    public static function variants(string $value): array
    {
        $ascii = self::toAscii($value);

        $candidates = [
            $value,
            self::lower($value),
            self::upper($value),
            self::title($value),
            $ascii,
            self::lower($ascii),
            self::title($ascii),
        ];

        return array_values(array_unique(array_filter(
            $candidates,
            static fn (string $v): bool => $v !== ''
        )));
    }

    public static function lower(string $value): string
    {
        // I -> ı and İ -> i must happen before the generic pass, or the
        // dotted capital collapses onto the wrong letter.
        return mb_strtolower(str_replace(['I', 'İ'], ['ı', 'i'], $value), 'UTF-8');
    }

    public static function upper(string $value): string
    {
        return mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $value), 'UTF-8');
    }

    public static function title(string $value): string
    {
        $lower = self::lower($value);

        return implode(' ', array_map(
            static function (string $word): string {
                if ($word === '') {
                    return $word;
                }

                return self::upper(mb_substr($word, 0, 1, 'UTF-8')) . mb_substr($word, 1, null, 'UTF-8');
            },
            explode(' ', $lower)
        ));
    }

    public static function toAscii(string $value): string
    {
        return strtr($value, self::ASCII);
    }
}
