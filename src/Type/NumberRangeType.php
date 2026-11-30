<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Criteria\RangeValue;
use MartCode\AdvancedSearch\Exception\InvalidValueException;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A numeric range. Separate from DateRangeType on purpose: the widget is two
 * narrow boxes rather than a calendar, and no timestamp conversion applies.
 * Collapsing the two is what forced the old engine to guess from a suffix in
 * the input name.
 */
final class NumberRangeType extends AbstractSearchType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver
            ->setDefaults([
                'scale' => 0,
                'min' => null,
                'max' => null,
                'allow_open_ended' => true,
            ])
            ->setAllowedTypes('scale', 'int')
            ->setAllowedTypes('min', ['null', 'int', 'float'])
            ->setAllowedTypes('max', ['null', 'int', 'float'])
            ->setAllowedTypes('allow_open_ended', 'bool');
    }

    /**
     * @param array<string, mixed> $options
     */
    public function normalize(mixed $input, array $options): mixed
    {
        if (!\is_array($input)) {
            return null;
        }

        $from = $this->parse($input['from'] ?? null, $options['scale']);
        $to = $this->parse($input['to'] ?? null, $options['scale']);

        if ($from === null && $to === null) {
            return null;
        }

        if (!$options['allow_open_ended'] && ($from === null || $to === null)) {
            return null;
        }

        return (new RangeValue($from, $to))->ordered();
    }

    private function parse(mixed $value, int $scale): int|float|null
    {
        if (self::isBlank($value)) {
            return null;
        }

        if (\is_int($value) || \is_float($value)) {
            return $scale === 0 ? (int)$value : (float)$value;
        }

        if (!\is_string($value)) {
            throw InvalidValueException::notANumber(get_debug_type($value));
        }

        // Turkish keyboards produce a comma decimal separator and thousands
        // dots. Rejecting "1.250,50" would be technically correct and
        // practically useless.
        $clean = str_replace([' ', '.'], ['', ''], trim($value));
        $clean = str_replace(',', '.', $clean);

        if (!is_numeric($clean)) {
            throw InvalidValueException::notANumber(trim($value));
        }

        return $scale === 0 ? (int)round((float)$clean) : (float)$clean;
    }

    public function getBlockPrefix(): string
    {
        return 'number_range';
    }

    public function getDefaultPredicate(): Predicate
    {
        return Predicate::BETWEEN;
    }

    public function getSortCategory(): string
    {
        return 'number';
    }
}
