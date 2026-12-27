<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Security;

/**
 * For frameworks that check the token themselves before your code runs: the
 * grid's forms also send it in the field the framework expects.
 */
interface NamedCsrfGuard extends CsrfGuard
{
    public function fieldName(): string;
}
