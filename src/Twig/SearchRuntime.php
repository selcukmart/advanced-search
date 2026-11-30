<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Twig;

use MartCode\AdvancedSearch\View\SearchFieldView;
use MartCode\AdvancedSearch\View\SearchView;
use Twig\Environment;
use Twig\Extension\RuntimeExtensionInterface;

/**
 * Renders theme blocks.
 *
 * Every piece of markup comes from a Twig block, so an application restyles
 * the panel by overriding one block rather than by patching PHP. A missing
 * block falls back to the bundle's own theme, so overriding two blocks and
 * inheriting the rest is the normal case.
 */
final class SearchRuntime implements RuntimeExtensionInterface
{
    public const DEFAULT_THEME = '@MartCodeAdvancedSearch/themes/default.html.twig';
    public const LIGHT_THEME = '@MartCodeAdvancedSearch/themes/light.html.twig';
    public const TAILWIND_THEME = '@MartCodeAdvancedSearch/themes/tailwind.html.twig';

    /** Short names `search_start(search, {theme: ...})` accepts; anything else must be a template name. */
    public const THEMES = ['default' => self::DEFAULT_THEME, 'light' => self::LIGHT_THEME, 'tailwind' => self::TAILWIND_THEME];

    /** @var array<int, string> theme chosen at search_start, per view, until search_end */
    private array $chosen = [];

    /** @var list<string> themes of the searches currently open, innermost last; fields render with the innermost */
    private array $open = [];

    public function __construct(
        private readonly Environment $twig,
        private readonly string $theme = self::DEFAULT_THEME,
        private readonly int $columns = 4,
        /** @var array<string, string> */
        private readonly array $labels = [],
        /** @var array{input_class?: string, button_class?: string} the host application's date picker hooks */
        private readonly array $datePicker = [],
    ) {
    }

    /**
     * A page picks its theme where the search starts, the way a form picks its
     * form theme: `search_start(search, {theme: 'light'})`. Without the option
     * nothing changes - the configured theme renders, exactly as before.
     *
     * @param array{theme?: string} $options
     */
    public function start(SearchView $search, array $options = []): string
    {
        $theme = isset($options['theme']) ? $this->resolve((string) $options['theme']) : $this->theme;
        $this->chosen[spl_object_id($search)] = $theme;
        $this->open[] = $theme;

        return $this->block('search_start', $this->context($search), $theme);
    }

    public function widget(SearchView $search): string
    {
        return $this->block('search_widget', $this->context($search), $this->themeOf($search));
    }

    public function end(SearchView $search): string
    {
        try {
            return $this->block('search_end', $this->context($search), $this->themeOf($search));
        } finally {
            unset($this->chosen[spl_object_id($search)]);
            array_pop($this->open);
        }
    }

    public function field(SearchFieldView $field): string
    {
        $name = 'search_field_' . $field->blockPrefix;
        $context = ['field' => $field, 'date_picker' => $this->datePicker];

        // An unknown block prefix renders as text rather than vanishing. A
        // field that silently fails to appear is the failure this bundle was
        // built to remove; degrading is the lesser evil.
        // A field view does not know its search; it renders with the theme of
        // the search being drawn around it (the innermost open one).
        $theme = $this->current();

        return $this->has($name, $context, $theme)
            ? $this->block($name, $context, $theme)
            : $this->block('search_field_text', $context, $theme);
    }

    public function sortLink(SearchFieldView $field, ?string $label = null): string
    {
        return $this->block('search_sort_link', ['field' => $field, 'label' => $label ?? $field->label], $this->current());
    }

    /**
     * @param array<string, mixed> $context
     */
    private function block(string $name, array $context, ?string $theme = null): string
    {
        $theme ??= $this->theme;
        foreach ($this->templates($theme) as $template) {
            $wrapper = $this->twig->load($template);

            if ($wrapper->hasBlock($name, $context)) {
                return $wrapper->renderBlock($name, $context);
            }
        }

        throw new \RuntimeException(sprintf(
            'Neither the theme "%s", the configured theme "%s" nor the bundle default defines block "%s".',
            $theme,
            $this->theme,
            $name
        ));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function has(string $name, array $context, string $theme): bool
    {
        foreach ($this->templates($theme) as $template) {
            if ($this->twig->load($template)->hasBlock($name, $context)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The chosen theme first, then the configured one, then the bundle default:
     * a block a theme does not define renders as it would have without it.
     *
     * @return list<string>
     */
    private function templates(string $theme): array
    {
        return array_values(array_unique([$theme, $this->theme, self::DEFAULT_THEME]));
    }

    /** @return array<string, mixed> */
    private function context(SearchView $search): array
    {
        return ['search' => $search, 'columns' => $this->columns, 'labels' => $this->labels, 'date_picker' => $this->datePicker];
    }

    private function themeOf(SearchView $search): string
    {
        return $this->chosen[spl_object_id($search)] ?? $this->theme;
    }

    private function current(): string
    {
        return $this->open === [] ? $this->theme : $this->open[array_key_last($this->open)];
    }

    private function resolve(string $theme): string
    {
        if (isset(self::THEMES[$theme])) {
            return self::THEMES[$theme];
        }
        if (str_starts_with($theme, '@') || str_contains($theme, '/')) {
            return $theme;
        }

        // A typo must not quietly render the default theme on a page that asked for another.
        throw new \InvalidArgumentException(sprintf('Unknown search theme "%s": use %s or a template name.', $theme, implode(', ', array_keys(self::THEMES))));
    }
}
