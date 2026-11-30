<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

/**
 * Marker for everything this bundle throws, so a host application can catch
 * the whole family without naming individual classes.
 */
interface SearchException extends \Throwable
{
}
