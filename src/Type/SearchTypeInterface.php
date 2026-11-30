<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Criteria\Predicate;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A kind of searchable field.
 *
 * Modelled on Symfony's form types: a tagged service, options validated by its
 * own OptionsResolver, a block prefix the Twig theme renders. The resemblance
 * is intentional — a team that has written a form type already knows this.
 */
interface SearchTypeInterface
{
    public function configureOptions(OptionsResolver $resolver): void;

    /**
     * Turns submitted input into the value a Filter carries.
     *
     * Returns null when the field was left blank, which is not the same as a
     * value of zero: an untouched select means "any", the string "0" means
     * "no". Conflating the two is a classic and long-lived bug.
     *
     * Storage-agnostic on purpose. A date comes out as a date, never as the
     * unix integer some column wants — criteria are stored and must survive a
     * change in how a column keeps its dates.
     *
     * @param array<string, mixed> $options resolved field options
     *
     * @throws \MartCode\AdvancedSearch\Exception\InvalidValueException when the input cannot be used
     */
    public function normalize(mixed $input, array $options): mixed;

    /** Twig block suffix: search_field_<prefix>. */
    public function getBlockPrefix(): string;

    /** Used when the field declares no predicate of its own. */
    public function getDefaultPredicate(): Predicate;

    /**
     * Which entry of sorting.default_direction applies to this type.
     * Text reads forwards, dates and numbers read backwards.
     */
    public function getSortCategory(): string;
}
