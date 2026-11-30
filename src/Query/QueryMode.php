<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Query;

/**
 * What the same criteria are being compiled for.
 *
 * LIST and COUNT are separate modes rather than separate code paths on
 * purpose. A listing and its row count that drift apart produce a page number
 * nobody can reach, and the drift is invisible until someone pages to the end.
 * Both go through the same joins and the same conditions; only the projection
 * differs.
 *
 * GROUP arrives with the grouping work. Declaring a case nobody compiles would
 * be the silent-skip failure this bundle exists to remove.
 */
enum QueryMode
{
    case LIST;
    case COUNT;
    case AGGREGATE;
}
