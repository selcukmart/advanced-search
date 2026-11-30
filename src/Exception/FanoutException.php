<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Exception;

final class FanoutException extends \RuntimeException implements SearchException
{
    public static function unsafeAggregate(string $schema): self
    {
        return new self(sprintf(
            'Schema "%s": an aggregate is running over a one-to-many join, which inflates the result. '
            . 'Set fanout.on_aggregate to "distinct" if counting distinct base rows answers the question, '
            . 'or restructure the query.',
            $schema
        ));
    }
}
