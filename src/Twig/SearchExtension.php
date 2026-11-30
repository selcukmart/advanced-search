<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * The functions a template calls. All work happens in the runtime, which Twig
 * only instantiates when one of these is actually used — a page that renders
 * no search panel pays nothing.
 */
final class SearchExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        $safe = ['is_safe' => ['html']];

        return [
            new TwigFunction('search_start', [SearchRuntime::class, 'start'], $safe),
            new TwigFunction('search_widget', [SearchRuntime::class, 'widget'], $safe),
            new TwigFunction('search_end', [SearchRuntime::class, 'end'], $safe),
            new TwigFunction('search_field', [SearchRuntime::class, 'field'], $safe),
            new TwigFunction('search_sort_link', [SearchRuntime::class, 'sortLink'], $safe),
        ];
    }
}
