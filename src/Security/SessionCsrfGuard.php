<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Security;

use RuntimeException;

final class SessionCsrfGuard implements CsrfGuard
{
    private const KEY = '_datagrid_csrf';

    public function token(): string
    {
        $this->ensureSession();
        $token = $_SESSION[self::KEY] ?? null;

        if (! is_string($token)) {
            $token = $_SESSION[self::KEY] = bin2hex(random_bytes(32));
        }

        return $token;
    }

    public function isValid(string $token): bool
    {
        return $token !== '' && hash_equals($this->token(), $token);
    }

    private function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && ! session_start()) {
            throw new RuntimeException('The data grid needs a session for its CSRF token. Call session_start() before any output.');
        }
    }
}
