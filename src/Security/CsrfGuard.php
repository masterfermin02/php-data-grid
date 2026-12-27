<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Security;

/**
 * Implement this to reuse your framework's CSRF token.
 */
interface CsrfGuard
{
    public function token(): string;

    public function isValid(string $token): bool;
}
