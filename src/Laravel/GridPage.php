<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Laravel;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\HtmlString;
use Masterfermin02\DataGrid\DataGrid;
use Masterfermin02\DataGrid\Http\Request as GridRequest;
use Masterfermin02\DataGrid\Http\Response as GridResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A Blade view with one or more grids. Return it from a route or controller:
 * it handles saves, redirects and exports, and otherwise shows the view.
 */
final readonly class GridPage implements Responsable
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(private string $view, private array $data) {}

    /**
     * @param  array<string, mixed>  $data  View data. Print each grid in it with {{ $name }}.
     */
    public static function make(string $view, array $data): self
    {
        return new self($view, $data);
    }

    /**
     * @param  Request  $request
     */
    public function toResponse($request): SymfonyResponse
    {
        $grids = array_filter($this->data, static fn (mixed $value): bool => $value instanceof DataGrid);
        $gridRequest = self::gridRequest($request);

        foreach ($grids as $grid) {
            $response = $grid->protectWith(new LaravelCsrfGuard($request))->handle($gridRequest);

            if ($response !== null) {
                return self::laravelResponse($response);
            }
        }

        $html = array_map(static fn (DataGrid $grid): HtmlString => new HtmlString($grid->render()), $grids);

        return response()->view($this->view, [...$this->data, ...$html]);
    }

    private static function gridRequest(Request $request): GridRequest
    {
        return new GridRequest(
            $request->getMethod(),
            // One leading slash only: "//host" would redirect to another site.
            '/'.ltrim($request->getBaseUrl().$request->getPathInfo(), '/\\'),
            self::withoutNulls($request->query->all()),
            self::withoutNulls($request->request->all()),
        );
    }

    /**
     * Laravel turns empty fields into null. The grid needs the empty text back
     * to tell a cleared field from one that was not sent.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private static function withoutNulls(array $values): array
    {
        array_walk_recursive($values, static function (mixed &$value): void {
            $value ??= '';
        });

        return $values;
    }

    private static function laravelResponse(GridResponse $response): SymfonyResponse
    {
        return $response->stream === null
            ? new Response('', $response->status, $response->headers)
            : new StreamedResponse($response->stream, $response->status, $response->headers);
    }
}
