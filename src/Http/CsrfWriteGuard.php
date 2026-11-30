<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The default guard: Symfony's own CSRF component.
 *
 * Not hand-rolled, because forgery protection is one of the things nobody
 * should be writing from scratch - and not borrowed from the host either,
 * because a bundle that expects a particular application's token class only
 * works inside that application.
 *
 * It brings its own token manager backed by session storage, so it needs
 * nothing switched on in the host's framework configuration: install the
 * bundle, import the routes, and writing is protected.
 *
 * An application with its own mechanism still replaces this through
 * saved_searches.write_guard.
 */
final class CsrfWriteGuard implements WriteGuardInterface
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $tokens,
        /** Namespaced by the prefix, so two panels never share an intention. */
        private readonly string $tokenId = 'mas',
    ) {
    }

    public function allows(Request $request): bool
    {
        $submitted = $request->request->get($this->fieldName());

        if (!\is_string($submitted) || $submitted === '') {
            return false;
        }

        return $this->tokens->isTokenValid(new CsrfToken($this->tokenId, $submitted));
    }

    /**
     * The form field this guard reads, and the theme writes.
     */
    public function fieldName(): string
    {
        return '_' . $this->tokenId . '_csrf';
    }

    public function token(): string
    {
        return $this->tokens->getToken($this->tokenId)->getValue();
    }
}
