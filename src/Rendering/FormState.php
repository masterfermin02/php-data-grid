<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Rendering;

/**
 * The open add/edit form. A null key means a new record.
 */
final readonly class FormState
{
    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $errors
     */
    public function __construct(
        public ?string $key,
        public array $values = [],
        public array $errors = [],
    ) {}
}
