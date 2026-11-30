<?php

declare(strict_types=1);

namespace MartCode\AdvancedSearch\Http;

use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Csrf\Exception\TokenNotFoundException;
use Symfony\Component\Security\Csrf\TokenStorage\TokenStorageInterface;

/**
 * Keeps the forgery token in whichever session the application actually has.
 *
 * Symfony's own SessionTokenStorage assumes Symfony started the session. Plenty
 * of real applications are half legacy: something calls session_start() during
 * bootstrap, and Symfony's NativeSessionStorage then refuses with "already
 * started by PHP" - which is a 500 on a page that was only trying to render a
 * filter panel.
 *
 * So the storage looks before it leaps:
 *
 *   - a session is already running   -> write into $_SESSION, because that IS
 *                                       the session and Symfony cannot adopt it
 *   - no session yet                 -> go through Symfony, which starts it
 *                                       properly with the configured handler
 *
 * The other order would be worse: starting one natively when Symfony has not
 * yet would make Symfony throw the same error later, from somewhere further
 * away from the cause.
 */
final class HybridTokenStorage implements TokenStorageInterface
{
    private const PREFIX = '_mcas_csrf/';

    public function __construct(private readonly RequestStack $requests)
    {
    }

    public function getToken(string $tokenId): string
    {
        $token = $this->read(self::PREFIX . $tokenId);

        if ($token === null) {
            throw new TokenNotFoundException(sprintf('The CSRF token with ID "%s" does not exist.', $tokenId));
        }

        return $token;
    }

    public function setToken(string $tokenId, string $token): void
    {
        $this->write(self::PREFIX . $tokenId, $token);
    }

    public function hasToken(string $tokenId): bool
    {
        return $this->read(self::PREFIX . $tokenId) !== null;
    }

    public function removeToken(string $tokenId): ?string
    {
        $key = self::PREFIX . $tokenId;
        $existing = $this->read($key);

        if ($this->nativeSessionIsRunning()) {
            unset($_SESSION[$key]);
        } else {
            $this->symfonySession()?->remove($key);
        }

        return $existing;
    }

    private function read(string $key): ?string
    {
        if ($this->nativeSessionIsRunning()) {
            $value = $_SESSION[$key] ?? null;

            return \is_string($value) ? $value : null;
        }

        $value = $this->symfonySession()?->get($key);

        return \is_string($value) ? $value : null;
    }

    private function write(string $key, string $value): void
    {
        if ($this->nativeSessionIsRunning()) {
            $_SESSION[$key] = $value;

            return;
        }

        /*
         * No session and no request either - a console command, or a test.
         * Dropping the token is right: there is nobody to protect, and
         * throwing would take down whatever was merely rendering.
         */
        $this->symfonySession()?->set($key, $value);
    }

    private function nativeSessionIsRunning(): bool
    {
        return \PHP_SESSION_ACTIVE === session_status();
    }

    private function symfonySession(): ?\Symfony\Component\HttpFoundation\Session\SessionInterface
    {
        try {
            return $this->requests->getSession();
        } catch (\Throwable) {
            return null;
        }
    }
}
