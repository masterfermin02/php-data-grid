<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Tests;

use Masterfermin02\DataGrid\Security\CsrfGuard;

final class FakeCsrfGuard implements CsrfGuard
{
    public function token(): string
    {
        return 'good-token';
    }

    public function isValid(string $token): bool
    {
        return $token === 'good-token';
    }
}
