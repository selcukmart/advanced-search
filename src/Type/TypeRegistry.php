<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Type;

use MartCode\AdvancedSearch\Exception\InvalidSchemaException;

/**
 * The known search types, keyed by class name.
 *
 * Asking for a type nobody registered throws. This is the single most
 * important behaviour in the class: the engine being replaced accepted such a
 * declaration, failed is_callable, and moved on without the field. Screens
 * shipped for years missing filters their own source code declared.
 */
final class TypeRegistry
{
    /** @var array<class-string<SearchTypeInterface>, SearchTypeInterface> */
    private array $types = [];

    /**
     * @param iterable<SearchTypeInterface> $types
     */
    public function __construct(iterable $types = [])
    {
        foreach ($types as $type) {
            $this->add($type);
        }
    }

    public function add(SearchTypeInterface $type): void
    {
        $this->types[$type::class] = $type;
    }

    public function has(string $class): bool
    {
        return isset($this->types[$class]);
    }

    /**
     * @param class-string<SearchTypeInterface> $class
     */
    public function get(string $class, string $fieldName = '(unknown)'): SearchTypeInterface
    {
        return $this->types[$class] ?? throw InvalidSchemaException::unknownType($fieldName, $class);
    }

    /** @return list<class-string<SearchTypeInterface>> */
    public function names(): array
    {
        return array_keys($this->types);
    }

    /** Registry holding the four types the bundle ships with. */
    public static function withDefaults(): self
    {
        return new self([
            new TextType(),
            new ChoiceType(),
            new DateRangeType(),
            new NumberRangeType(),
        ]);
    }
}
