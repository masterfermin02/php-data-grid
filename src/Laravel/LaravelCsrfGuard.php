<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Laravel;

use Illuminate\Http\Request;
use Masterfermin02\DataGrid\Security\NamedCsrfGuard;

/**
 * Uses the CSRF token of the Laravel session, so the grid's forms also pass
 * the check in Laravel's "web" middleware.
 */
final readonly class LaravelCsrfGuard implements NamedCsrfGuard
{
    public function __construct(private Request $request) {}

    public function fieldName(): string
    {
        return '_token';
    }

    public function token(): string
    {
        return $this->request->session()->token();
    }

    public function isValid(string $token): bool
    {
        return $token !== '' && hash_equals($this->token(), $token);
    }
}
