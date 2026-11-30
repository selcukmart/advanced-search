<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Criteria\Predicate;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class TextType extends AbstractSearchType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver
            ->setDefaults([
                // Overrides text.strategy for this field alone. A phone column
                // wants its own normalisation, not the generic one.
                'strategy' => null,
                'placeholder' => null,
            ])
            ->setAllowedValues('strategy', [null, 'like', 'collation', 'fulltext', 'phone'])
            ->setAllowedTypes('placeholder', ['null', 'string']);
    }

    public function getBlockPrefix(): string
    {
        return 'text';
    }

    public function getDefaultPredicate(): Predicate
    {
        return Predicate::CONTAINS;
    }
}
