<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Criteria\Predicate;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class ChoiceType extends AbstractSearchType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver
            ->setRequired('choices')
            ->setAllowedTypes('choices', ['array', 'callable'])

            ->setDefaults([
                'multiple' => false,
                'placeholder' => null,

                /*
                 * Cascading selects: whose value narrows this list.
                 *
                 * A string for one (kurum -> sube), a list for several. The
                 * second case is real: a group belongs to a branch AND to a
                 * season, and narrowing by only one of them still leaves the
                 * operator scrolling past two thousand entries.
                 */
                'depends_on' => null,

                /*
                 * Which parent each choice belongs to, as value => parent.
                 *
                 * This is what lets the cascade run in the browser: narrowing
                 * kurum narrows sube with no request at all. A round trip per
                 * selection needs an endpoint, and an endpoint that lists rows
                 * needs its own authorisation story - filtering what the
                 * server already decided this operator may see needs neither.
                 *
                 * With one dependency: value => parent value.
                 * With several:        value => [field name => parent value].
                 *
                 * Optional. A flat list declares nothing and behaves as before.
                 */
                'choice_parents' => [],
            ])
            ->setAllowedTypes('multiple', 'bool')
            ->setAllowedTypes('placeholder', ['null', 'string'])
            ->setAllowedTypes('depends_on', ['null', 'string', 'array'])
            ->setAllowedTypes('choice_parents', ['array', 'callable']);
    }

    public function normalize(mixed $input, array $options): mixed
    {
        if (self::isBlank($input)) {
            return null;
        }

        if ($options['multiple']) {
            $values = array_values(array_filter(
                (array)$input,
                static fn ($v): bool => !self::isBlank($v)
            ));

            return $values === [] ? null : $values;
        }

        return \is_array($input) ? reset($input) : $input;
    }

    public function getBlockPrefix(): string
    {
        return 'choice';
    }

    public function getDefaultPredicate(): Predicate
    {
        return Predicate::EQUALS;
    }

    public function getSortCategory(): string
    {
        return 'choice';
    }
}
