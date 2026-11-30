<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * May this request write?
 *
 * Saving and deleting change rows, so they need cross-site request forgery
 * protection - and a firewall is NOT that. A firewall establishes that a
 * request carries a logged-in session; forgery works precisely because the
 * victim's browser attaches that session to a request they never made.
 *
 * The bundle cannot ship the check itself: every application has its own token
 * mechanism, and guessing wrong would ship a hole into every project that
 * installs this.
 *
 * So the application supplies it, and the default {@see DenyAllWriteGuard}
 * REFUSES. An endpoint whose unconfigured state is "open" is an endpoint that
 * ships holes; this one is closed until someone decides otherwise.
 */
interface WriteGuardInterface
{
    public function allows(Request $request): bool;
}
