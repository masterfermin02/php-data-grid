<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Http;

use Closure;

final readonly class Response
{
    /**
     * @param  array<string, string>  $headers
     * @param  (Closure(): void)|null  $stream  prints the body
     */
    public function __construct(
        public int $status,
        public array $headers = [],
        public ?Closure $stream = null,
    ) {}

    public static function redirect(string $url): self
    {
        return new self(303, ['Location' => $url]);
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        if ($this->stream !== null) {
            ($this->stream)();
        }
    }
}
