<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

/**
 * How a date lives in the column.
 *
 * Long-running schemas rarely store dates one way. UNIX exists because a
 * calendar widget hands over a date string while the column holds an integer;
 * the conversion belongs to the field declaration, not to every caller.
 */
enum Storage: string
{
    case NATIVE = 'native';
    case UNIX = 'unix';
}
