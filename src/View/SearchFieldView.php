<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\View;

/**
 * Everything a theme needs about one field, and nothing a theme should have
 * to work out for itself.
 *
 * No PHP class in this bundle emits HTML. The engine being replaced built
 * markup inside the renderer, which is why its saved-search and statistics
 * buttons were printed unconditionally and a screen that used neither still
 * showed them.
 */
final class SearchFieldView
{
    /**
     * @param array<int|string, string> $choices
     * @param array<string, mixed>      $options passthrough for custom themes
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        /**
         * Carried on the field rather than threaded through the render
         * context, so a field block is self-contained: an application
         * overriding one block gets the prefix without knowing where it came
         * from.
         */
        public readonly string $prefix,
        public readonly string $blockPrefix,
        public readonly string $inputName,
        public readonly mixed $value = null,
        public readonly array $choices = [],
        /**
         * Whose values narrow this list, always as a list of field names -
         * even when the schema declared just one, so a theme never has to ask.
         *
         * @var list<string>
         */
        public readonly array $dependsOn = [],
        /**
         * Which parents each choice belongs to, normalised to
         * value => [field name => parent value].
         *
         * Empty for a flat list.
         *
         * @var array<array-key, array<string, scalar>>
         */
        public readonly array $choiceParents = [],
        public readonly bool $visible = true,
        public readonly ?string $help = null,
        public readonly ?string $rejected = null,
        public readonly bool $orderable = false,
        public readonly ?string $sortUrl = null,
        public readonly ?string $sortDirection = null,
        public readonly bool $sorted = false,
        public readonly array $options = [],
    ) {
    }

    /** Input name for the lower bound of a range field. */
    public function fromName(): string
    {
        return $this->inputName . '[from]';
    }

    public function toName(): string
    {
        return $this->inputName . '[to]';
    }

    /**
     * Sticky values: after a search the boxes show what was searched for.
     * Losing this is the difference between a form and a form you can correct.
     */
    public function fromValue(): mixed
    {
        return \is_array($this->value) ? ($this->value['from'] ?? null) : null;
    }

    public function toValue(): mixed
    {
        return \is_array($this->value) ? ($this->value['to'] ?? null) : null;
    }

    public function hasValue(): bool
    {
        if ($this->value === null) {
            return false;
        }

        return \is_array($this->value) ? array_filter($this->value, static fn ($v): bool => $v !== null && $v !== '') !== [] : true;
    }

    /** @param scalar $candidate */
    public function isSelected(mixed $candidate): bool
    {
        if (\is_array($this->value)) {
            return \in_array((string)$candidate, array_map('strval', $this->value), true);
        }

        return $this->value !== null && (string)$this->value === (string)$candidate;
    }

    public function option(string $name, mixed $default = null): mixed
    {
        return $this->options[$name] ?? $default;
    }
}
