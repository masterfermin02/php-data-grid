<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Http;

/**
 * The few parts of an HTTP request the grid needs. Build it from your
 * framework's request, or call fromGlobals() in plain PHP.
 */
final readonly class Request
{
    /**
     * @param  array<array-key, mixed>  $query
     * @param  array<array-key, mixed>  $post
     */
    public function __construct(
        public string $method = 'GET',
        public string $path = '/',
        public array $query = [],
        public array $post = [],
    ) {}

    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = is_string($uri) ? strtok($uri, '?') : '/';

        return new self(
            is_string($method) ? strtoupper($method) : 'GET',
            // One leading slash only: "//host" would redirect to another site.
            '/'.ltrim($path === false ? '/' : $path, '/\\'),
            $_GET,
            $_POST,
        );
    }
}
