<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\State;

/**
 * The default. Saved searches are shared by everyone who can reach the screen.
 */
final class NullViewerProvider implements ViewerProviderInterface
{
    public function currentViewer(): ?string
    {
        return null;
    }
}
