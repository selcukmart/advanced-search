<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Criteria\Predicate;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Options every field carries, whatever its type.
 *
 * The resolver is strict by construction: an option nobody declared makes the
 * schema fail to build. That is the point — a typo in a field declaration
 * should not produce a screen that silently lacks a filter.
 */
abstract class AbstractSearchType implements SearchTypeInterface
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver
            ->setRequired('column')
            ->setAllowedTypes('column', 'string')

            ->setDefaults([
                'label' => null,
                'help' => null,

                // Joins this field needs. Naming them is what lets the query
                // layer leave every other join out.
                'needsJoin' => [],

                // Extra SELECT contribution, e.g. 'ti.ad AS TEACHER_NAME'.
                'select' => null,

                'predicate' => null,
                'orderable' => false,
                'groupable' => false,
                'groupLabel' => null,
                'first_direction' => null,

                // Field takes part in SELECT and JOIN but never in WHERE.
                // Carried over from the old engine's dont_use_in_sql, which
                // existed for computed columns you can show but not filter.
                'dont_use_in_sql' => false,

                // Deep links: ?durum=1 populates this field. Only declared
                // parameters are read, so no column name can arrive from input.
                'query_param' => null,

                'always_visible' => false,

                // Service id of a CustomPredicateInterface. A service id, not
                // a callable from input: the declaration chooses the target.
                'custom_predicate' => null,

                /*
                 * Per-field data for a custom predicate or a custom theme
                 * block. The bundle never reads inside it.
                 *
                 * Every form library ends up with one of these - Symfony Form
                 * calls it attr. Without it a custom predicate has nowhere to
                 * learn that this field spans two columns, and the only
                 * alternatives are a service per field or deriving the second
                 * column from the first by string surgery.
                 */
                'extra' => [],
            ])

            ->setAllowedTypes('label', ['null', 'string'])
            ->setAllowedTypes('help', ['null', 'string'])
            ->setAllowedTypes('needsJoin', ['string', 'string[]'])
            ->setAllowedTypes('select', ['null', 'string'])
            ->setAllowedTypes('predicate', ['null', Predicate::class])
            ->setAllowedTypes('orderable', 'bool')
            ->setAllowedTypes('groupable', 'bool')
            ->setAllowedTypes('groupLabel', ['null', 'string'])
            ->setAllowedValues('first_direction', [null, 'asc', 'desc'])
            ->setAllowedTypes('dont_use_in_sql', 'bool')
            ->setAllowedTypes('query_param', ['null', 'string'])
            ->setAllowedTypes('always_visible', 'bool')
            ->setAllowedTypes('custom_predicate', ['null', 'string'])
            ->setAllowedTypes('extra', 'array')

            ->setNormalizer('needsJoin', static fn ($r, $value): array => (array)$value);
    }

    public function normalize(mixed $input, array $options): mixed
    {
        if (self::isBlank($input)) {
            return null;
        }

        return \is_string($input) ? trim($input) : $input;
    }

    /**
     * "Not filled in" versus "filled in with a falsy value".
     *
     * The string "0" and the integer 0 are values. An empty string, null and
     * an empty array are absence. A naive truthiness check drops the first
     * group, which is how a "Status: No" filter silently stops working.
     */
    protected static function isBlank(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (\is_string($value)) {
            return trim($value) === '';
        }

        return \is_array($value) && $value === [];
    }

    public function getDefaultPredicate(): Predicate
    {
        return Predicate::EQUALS;
    }

    public function getSortCategory(): string
    {
        return 'text';
    }
}
