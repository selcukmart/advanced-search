<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\State;

/**
 * Opaque, unguessable, and the same shape the old URLs used, so existing
 * bookmarks and habits keep looking familiar:
 *
 *     /admin/ogrenciler/index.php?tip=1&search_query=2dcc5539fe71ed47176c655815e055e1
 */
final class TokenGenerator
{
    public function generate(): string
    {
        return bin2hex(random_bytes(16));
    }
}
