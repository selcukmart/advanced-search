<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\State;

/**
 * Who is looking at the screen.
 *
 * Deliberately NOT used for which fields an operator keeps open - the browser
 * already separates those, and asking an application for an identity just to
 * remember a checkbox would make the bundle harder to install for nothing.
 *
 * It exists for saved searches, where a row in a table needs an owner. Without
 * one there is no "my searches" and anyone can delete anyone else's.
 *
 * Returning null is a legitimate answer: an application with no user concept
 * gets saved searches that everyone shares, which is the honest behaviour
 * rather than a broken one.
 */
interface ViewerProviderInterface
{
    public function currentViewer(): ?string;
}
