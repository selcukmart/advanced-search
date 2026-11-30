<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

/**
 * Submitted input a field cannot use: a date that will not parse, a number
 * that is not one.
 *
 * A runtime exception on purpose, not a logic one. A wrong schema is the
 * developer's mistake and stops the container; wrong input is the operator's
 * and must never take the screen down. The factory catches this, records why,
 * and lets the view say so.
 */
final class InvalidValueException extends \RuntimeException implements SearchException
{
    public static function notADate(string $value, string $format): self
    {
        return new self(sprintf('"%s" is not a date in format %s.', $value, $format));
    }

    public static function notANumber(string $value): self
    {
        return new self(sprintf('"%s" is not a number.', $value));
    }
}
