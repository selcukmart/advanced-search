<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Criteria\Predicate;
use MartCode\AdvancedSearch\Criteria\RangeValue;
use MartCode\AdvancedSearch\Exception\InvalidValueException;
use MartCode\AdvancedSearch\Schema\Storage;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class DateRangeType extends AbstractSearchType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver
            ->setDefaults([
                'storage' => Storage::NATIVE,
                'input_format' => 'd.m.Y',

                // Search the same column broken down by day, month or year.
                // The old engine called this field_postfix and resolved it
                // through a callback keyed by a suffix in the input name.
                'granularity' => 'day',

                // An open bound is legitimate: "everything after March".
                'allow_open_ended' => true,
            ])
            ->setAllowedTypes('storage', Storage::class)
            ->setAllowedTypes('input_format', 'string')
            ->setAllowedValues('granularity', ['day', 'month', 'year'])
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

        $from = $this->parse($input['from'] ?? null, $options['input_format']);
        $to = $this->parse($input['to'] ?? null, $options['input_format']);

        if ($from === null && $to === null) {
            return null;
        }

        if (!$options['allow_open_ended'] && ($from === null || $to === null)) {
            return null;
        }

        /*
         * The upper bound names a period, so it has to cover that whole
         * period. Comparing against its first instant is the off-by-one that
         * makes an operator swear the last record is missing.
         *
         * Expanding the bound rather than wrapping the column in YEAR() or
         * DATE_FORMAT() keeps the comparison index-friendly and portable. The
         * old engine solved the same need with a callback keyed by a suffix
         * in the input name.
         */
        if ($to !== null) {
            $to = match ($options['granularity']) {
                'year' => $to->modify('last day of december')->setTime(23, 59, 59),
                'month' => $to->modify('last day of this month')->setTime(23, 59, 59),
                default => $to->setTime(23, 59, 59),
            };
        }

        return (new RangeValue($from, $to))->ordered();
    }

    private function parse(mixed $value, string $format): ?\DateTimeImmutable
    {
        if (self::isBlank($value) || !\is_string($value)) {
            return null;
        }

        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);

        if ($date === false) {
            throw InvalidValueException::notADate($value, $format);
        }

        return $date;
    }

    public function getBlockPrefix(): string
    {
        return 'date_range';
    }

    public function getDefaultPredicate(): Predicate
    {
        return Predicate::BETWEEN;
    }

    public function getSortCategory(): string
    {
        return 'date';
    }
}
