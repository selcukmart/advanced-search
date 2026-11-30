<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Schema;

enum JoinKind: string
{
    case INNER = 'inner';
    case LEFT = 'left';
}
