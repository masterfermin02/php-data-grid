<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

use Closure;
use Generator;
use InvalidArgumentException;
use LogicException;
use Masterfermin02\DataGrid\DataSource\DataSource;
use Masterfermin02\DataGrid\DataSource\ResolvesReferences;
use Masterfermin02\DataGrid\DataSource\Transactional;
use Masterfermin02\DataGrid\DataSource\WritableDataSource;
use Masterfermin02\DataGrid\Export\Exporter;
use Masterfermin02\DataGrid\Export\ExportFormat;
use Masterfermin02\DataGrid\Http\Request;
use Masterfermin02\DataGrid\Http\Response;
use Masterfermin02\DataGrid\Rendering\FormState;
use Masterfermin02\DataGrid\Rendering\GridView;
use Masterfermin02\DataGrid\Rendering\HtmlRenderer;
use Masterfermin02\DataGrid\Rendering\Labels;
use Masterfermin02\DataGrid\Rendering\Renderer;
use Masterfermin02\DataGrid\Security\CsrfGuard;
use Masterfermin02\DataGrid\Security\NamedCsrfGuard;
use Masterfermin02\DataGrid\Security\SessionCsrfGuard;
use RuntimeException;

final class DataGrid
{
    private const EXPORT_CHUNK = 500;

    /** @var array<string, Column> */
    private array $columns = [];

    private int $perPage = 25;

    private ?string $defaultSort = null;

    private bool $defaultDescending = false;

    private bool $canCreate = false;

    /** @var bool|Closure(array<string, mixed>): bool */
    private bool|Closure $canEdit = false;

    /** @var bool|Closure(array<string, mixed>): bool */
    private bool|Closure $canDelete = false;

    /** @var list<ExportFormat> */
    private array $exports = [];

    private bool $selectable = false;

    private Labels $labels;

    private Renderer $renderer;

    private ?CsrfGuard $csrf = null;

    private ?Request $request = null;

    private ?FilterSet $filters = null;

    /** @var array<string, array<int|string, string>> every label of a reference, by column */
    private array $references = [];

    private ?FormState $failedForm = null;

    private ?string $error = null;

    private function __construct(private readonly string $id, private readonly DataSource $source)
    {
        if (preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/D', $id) !== 1) {
            throw new InvalidArgumentException("Invalid grid id: \"{$id}\".");
        }

        $this->labels = Labels::english();
        $this->renderer = new HtmlRenderer;
    }

    /**
     * @param  string  $id  Unique on the page; it also prefixes the grid's request parameters.
     */
    public static function make(string $id, DataSource $source): self
    {
        return new self($id, $source);
    }

    public function columns(Column ...$columns): self
    {
        $this->columns = [];

        foreach ($columns as $column) {
            if ($column->reference !== null && ! $this->source instanceof ResolvesReferences) {
                throw new LogicException("This data source cannot look up references. Use options() for \"{$column->name}\".");
            }

            $this->columns[$column->name] = $column;
        }

        return $this;
    }

    public function perPage(int $rows): self
    {
        if ($rows < 1) {
            throw new InvalidArgumentException('perPage() needs at least 1 row.');
        }

        $this->perPage = $rows;

        return $this;
    }

    public function defaultSort(string $column, bool $descending = false): self
    {
        $this->defaultSort = $column;
        $this->defaultDescending = $descending;

        return $this;
    }

    public function allowCreate(bool $allow = true): self
    {
        $this->canCreate = $allow;

        return $this->requireWritable($allow);
    }

    /**
     * @param  bool|Closure(array<string, mixed>): bool  $allow  a closure decides row by row
     */
    public function allowEdit(bool|Closure $allow = true): self
    {
        $this->canEdit = $allow;

        return $this->requireWritable($allow !== false);
    }

    /**
     * @param  bool|Closure(array<string, mixed>): bool  $allow  a closure decides row by row
     */
    public function allowDelete(bool|Closure $allow = true): self
    {
        $this->canDelete = $allow;

        return $this->requireWritable($allow !== false);
    }

    /**
     * With no arguments, every format is offered.
     */
    public function exportable(ExportFormat ...$formats): self
    {
        $this->exports = $formats === [] ? ExportFormat::cases() : array_values($formats);

        return $this;
    }

    /**
     * Let people tick several rows, to delete or export them together. It offers
     * what allowDelete() and exportable() allow, and their rules hold for each row.
     */
    public function selectable(bool $selectable = true): self
    {
        $this->selectable = $selectable;

        return $this;
    }

    public function labels(Labels $labels): self
    {
        $this->labels = $labels;

        return $this;
    }

    public function renderWith(Renderer $renderer): self
    {
        $this->renderer = $renderer;

        return $this;
    }

    public function protectWith(CsrfGuard $guard): self
    {
        $this->csrf = $guard;

        return $this;
    }

    /**
     * Process the request. Call it before printing anything: when it returns a
     * response (a redirect after saving, or an export), send that and stop.
     */
    public function handle(?Request $request = null): ?Response
    {
        $this->request = $request ?? Request::fromGlobals();
        $this->filters = null;
        $this->references = [];
        $this->failedForm = null;
        $this->error = null;

        if ($this->request->method === 'POST') {
            return $this->handlePost();
        }

        $format = ExportFormat::tryFrom($this->param('export'));

        return $format !== null && in_array($format, $this->exports, true) ? $this->export($format, $this->allRows()) : null;
    }

    public function render(): string
    {
        $this->request ??= Request::fromGlobals();

        // A read-only grid has no forms to protect, so it needs no session.
        $csrf = $this->acceptsForms() ? $this->csrf ??= new SessionCsrfGuard : null;

        $criteria = $this->criteria();
        $total = $this->source->count($criteria);
        $pages = max(1, (int) ceil($total / $this->perPage));
        $page = min($pages, max(1, (int) $this->param('page')));
        $criteria = $criteria->slice($this->perPage, ($page - 1) * $this->perPage);

        $rows = $this->source->fetch($criteria);
        $form = $this->failedForm ?? $this->requestedForm();

        return $this->renderer->render(new GridView(
            id: $this->id,
            keyName: $this->source->keyName(),
            path: $this->request->path,
            columns: array_values(array_map(
                fn (Column $c): Column => $c->filterable || ($form !== null && $c->editable) ? $this->withAllLabels($c) : $this->withLabelsFor($c, $rows),
                $this->columns,
            )),
            rows: $rows,
            criteria: $criteria,
            filters: $this->filters()->values,
            page: $page,
            pages: $pages,
            total: $total,
            exports: $this->exports,
            foreignQuery: array_diff_key($this->request->query, [$this->id => true]),
            url: $this->url(...),
            canCreate: $this->canCreate,
            hasActions: $this->canEdit !== false || $this->canDelete !== false,
            canEdit: fn (array $row): bool => $this->allows($this->canEdit, $row),
            canDelete: fn (array $row): bool => $this->allows($this->canDelete, $row),
            form: $form,
            notice: $this->notice(),
            error: $this->error,
            csrfToken: $csrf?->token() ?? '',
            labels: $this->labels,
            selectable: $this->selectable && ($this->exports !== [] || $this->canDelete !== false),
            hasDelete: $this->canDelete !== false,
            csrfField: $csrf instanceof NamedCsrfGuard ? $csrf->fieldName() : null,
        ));
    }

    /**
     * The default stylesheet, ready to print in the page head.
     */
    public static function styles(): string
    {
        return '<style>'.self::asset('datagrid.css').'</style>';
    }

    /**
     * Optional script: moves around the grid without reloading and confirms deletions.
     */
    public static function scripts(): string
    {
        return '<script>'.self::asset('datagrid.js').'</script>';
    }

    private function handlePost(): ?Response
    {
        $input = $this->request?->post[$this->id] ?? null;

        // The form belongs to another grid, or to the page itself.
        if (! is_array($input) || ! $this->acceptsForms()) {
            return null;
        }

        $this->csrf ??= new SessionCsrfGuard;
        $action = self::string($input, 'action');
        $key = self::string($input, 'key');
        $data = is_array($input['data'] ?? null) ? $input['data'] : [];

        if (! $this->csrf->isValid(self::string($input, 'token'))) {
            $this->error = $this->labels->expired;

            if ($action === 'create' && $this->canCreate) {
                $this->failedForm = new FormState(null, $this->submitted($data));
            }

            return null;
        }

        return match ($action) {
            'create' => $this->canCreate ? $this->save(null, $data) : $this->deny(),
            'update' => $this->isAllowedOn($this->canEdit, $key) ? $this->save($key, $data) : $this->deny(),
            'delete' => $this->isAllowedOn($this->canDelete, $key) ? $this->delete($key) : $this->deny(),
            'delete-selected', 'export-csv', 'export-json' => $this->selectable ? $this->handleSelection($action, $input['keys'] ?? null) : $this->deny(),
            default => null,
        };
    }

    private function handleSelection(string $action, mixed $input): ?Response
    {
        $keys = array_values(array_unique(array_filter(is_array($input) ? $input : [], static fn (mixed $key): bool => is_string($key) && $key !== '')));

        if ($keys === []) {
            $this->error = $this->labels->noSelection;

            return null;
        }

        if ($action === 'delete-selected') {
            return $this->deleteSelected($keys);
        }

        $format = ExportFormat::from(substr($action, strlen('export-')));

        return in_array($format, $this->exports, true)
            ? $this->export($format, $this->labelled(array_values(array_filter(array_map($this->source->find(...), $keys)))))
            : $this->deny();
    }

    /**
     * Rows that may not be deleted are left alone and counted in the notice.
     *
     * @param  list<string>  $keys
     */
    private function deleteSelected(array $keys): ?Response
    {
        $deleted = 0;
        $delete = function () use ($keys, &$deleted): void {
            foreach ($keys as $key) {
                if ($this->isAllowedOn($this->canDelete, $key)) {
                    $this->writable()->delete($key);
                    $deleted++;
                }
            }
        };

        $this->source instanceof Transactional ? $this->source->transaction($delete) : $delete();

        return $deleted === 0
            ? $this->deny()
            : Response::redirect($this->url(['notice' => "deleted-{$deleted}-".(count($keys) - $deleted)]));
    }

    private function notice(): ?string
    {
        $notice = $this->param('notice');

        if (preg_match('/^deleted-(\d{1,6})-(\d{1,6})$/D', $notice, $counts) === 1) {
            return sprintf($this->labels->deletedMany, $counts[1])
                .((int) $counts[2] > 0 ? ' '.sprintf($this->labels->notDeleted, $counts[2]) : '');
        }

        return match ($notice) {
            'saved' => $this->labels->saved,
            'deleted' => $this->labels->deleted,
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private function save(?string $key, array $data): ?Response
    {
        $submitted = $this->submitted($data);
        $values = $errors = [];

        foreach ($this->columns as $name => $column) {
            if (! $column->editable) {
                continue;
            }

            if (! array_key_exists($name, $submitted)) {
                // On update, a field that was not sent keeps its value.
                if ($key === null && $column->required) {
                    $errors[$name] = $this->labels->required;
                }

                continue;
            }

            $value = $submitted[$name];

            if ($value === '' && $column->required) {
                $errors[$name] = $this->labels->required;
            } elseif ($value !== '' && ! $this->isValid($column, $value)) {
                $errors[$name] = $this->labels->invalid;
            } else {
                $values[$name] = $column->type->toStorage($value);
            }
        }

        if ($errors !== [] || ($key === null && $values === [])) {
            $this->error = $this->labels->fixErrors;
            $this->failedForm = new FormState($key, $submitted, $errors);

            return null;
        }

        $key === null ? $this->writable()->insert($values) : $this->writable()->update($key, $values);

        return Response::redirect($this->url(['notice' => 'saved']));
    }

    private function delete(string $key): Response
    {
        $this->writable()->delete($key);

        return Response::redirect($this->url(['notice' => 'deleted']));
    }

    private function deny(): null
    {
        $this->error = $this->labels->notAllowed;

        return null;
    }

    private function isValid(Column $column, string $value): bool
    {
        return $column->type === ColumnType::Select
            ? array_key_exists($value, $this->withAllLabels($column)->options)
            : $column->type->accepts($value);
    }

    /**
     * Submitted text for the editable columns; anything else is dropped.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<string, string>
     */
    private function submitted(array $data): array
    {
        $values = [];

        foreach ($this->columns as $name => $column) {
            if ($column->editable && is_string($data[$name] ?? null)) {
                $values[$name] = $column->type === ColumnType::LongText ? $data[$name] : trim($data[$name]);
            }
        }

        return $values;
    }

    private function requestedForm(): ?FormState
    {
        if ($this->canCreate && $this->param('new') !== '') {
            return new FormState(null);
        }

        $key = $this->param('edit');
        $row = $key === '' || $this->canEdit === false ? null : $this->source->find($key);

        return $row !== null && $this->allows($this->canEdit, $row) ? new FormState($key, $row) : null;
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function export(ExportFormat $format, iterable $rows): Response
    {
        $columns = array_values(array_filter($this->columns, static fn (Column $c): bool => ! $c->hidden));

        return new Response(200, [
            'Content-Type' => $format->contentType(),
            'Content-Disposition' => "attachment; filename=\"{$this->id}.{$format->value}\"",
            'X-Content-Type-Options' => 'nosniff',
        ], function () use ($format, $columns, $rows): void {
            $stream = fopen('php://output', 'wb');

            if ($stream === false) {
                throw new RuntimeException('The export stream could not be opened.');
            }

            (new Exporter)->write($stream, $format, $columns, $rows);
            fclose($stream);
        });
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function allRows(): Generator
    {
        $criteria = $this->criteria();
        $offset = 0;

        do {
            $rows = $this->source->fetch($criteria->slice(self::EXPORT_CHUNK, $offset));

            yield from $this->labelled($rows);

            $offset += self::EXPORT_CHUNK;
        } while (count($rows) === self::EXPORT_CHUNK);
    }

    /**
     * Put the text of the other table in the place of each key.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function labelled(array $rows): array
    {
        foreach ($this->columns as $name => $column) {
            if ($column->reference === null || $column->hidden) {
                continue;
            }

            $labels = $this->withLabelsFor($column, $rows)->options;

            foreach ($rows as $i => $row) {
                $rows[$i][$name] = $labels[self::string($row, $name)] ?? $row[$name] ?? null;
            }
        }

        return $rows;
    }

    /**
     * A column that refers to another table, turned into a plain list of options.
     */
    private function withAllLabels(Column $column): Column
    {
        return $column->reference === null || ! $this->source instanceof ResolvesReferences
            ? $column
            : $column->options($this->references[$column->name] ??= $this->source->referenceLabels($column->reference));
    }

    /**
     * Like withAllLabels(), but only with what these rows need.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function withLabelsFor(Column $column, array $rows): Column
    {
        if ($column->reference === null || ! $this->source instanceof ResolvesReferences) {
            return $column;
        }

        $keys = array_values(array_unique(array_filter(array_column($rows, $column->name), is_scalar(...))));

        return $column->options($this->source->referenceLabels($column->reference, $keys));
    }

    private function criteria(): Criteria
    {
        $searchable = array_filter($this->columns, static fn (Column $c): bool => $c->searchable);
        $requested = $this->columns[$this->param('sort')] ?? null;
        $sortRequested = $requested !== null && $requested->sortable;

        return new Criteria(
            search: trim($this->param('q')),
            searchColumns: array_keys($searchable),
            sort: $sortRequested ? $requested->name : $this->defaultSort,
            descending: $sortRequested ? $this->param('dir') === 'desc' : $this->defaultDescending,
            limit: $this->perPage,
            filters: $this->filters()->filters,
            references: array_filter(array_map(static fn (Column $c): ?Reference => $c->reference, $this->columns)),
        );
    }

    private function filters(): FilterSet
    {
        $state = $this->request?->query[$this->id] ?? null;

        return $this->filters ??= FilterSet::fromInput(
            array_map(fn (Column $c): Column => $c->filterable ? $this->withAllLabels($c) : $c, $this->columns),
            is_array($state) ? $state['filter'] ?? null : null,
        );
    }

    /**
     * Link to this page with changes to the grid state. One-off parameters
     * (open form, notice, export) are dropped unless set in $changes.
     *
     * @param  array<string, scalar|array<string, mixed>|null>  $changes
     */
    private function url(array $changes = []): string
    {
        $state = ['filter' => $this->filters()->values];

        foreach (['q', 'sort', 'dir', 'page'] as $name) {
            $state[$name] = $this->param($name);
        }

        $state = array_filter([...$state, ...$changes], static fn (mixed $v): bool => $v !== null && $v !== '' && $v !== []);
        $query = $this->request->query ?? [];
        unset($query[$this->id]);

        if ($state !== []) {
            $query[$this->id] = $state;
        }

        return ($this->request->path ?? '/').($query === [] ? '' : '?'.http_build_query($query));
    }

    private function param(string $name): string
    {
        $state = $this->request?->query[$this->id] ?? null;

        return is_array($state) ? self::string($state, $name) : '';
    }

    /**
     * @param  array<array-key, mixed>  $values
     */
    private static function string(array $values, string $name): string
    {
        $value = $values[$name] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  bool|Closure(array<string, mixed>): bool  $rule
     */
    private function isAllowedOn(bool|Closure $rule, string $key): bool
    {
        $row = $rule === false || $key === '' ? null : $this->source->find($key);

        return $row !== null && $this->allows($rule, $row);
    }

    /**
     * @param  bool|Closure(array<string, mixed>): bool  $rule
     * @param  array<string, mixed>  $row
     */
    private function allows(bool|Closure $rule, array $row): bool
    {
        return $rule instanceof Closure ? $rule($row) : $rule;
    }

    private function acceptsForms(): bool
    {
        return $this->isWritable() || $this->selectable;
    }

    private function isWritable(): bool
    {
        return $this->canCreate || $this->canEdit !== false || $this->canDelete !== false;
    }

    private function requireWritable(bool $needed): self
    {
        if ($needed) {
            $this->writable();
        }

        return $this;
    }

    private function writable(): WritableDataSource
    {
        return $this->source instanceof WritableDataSource
            ? $this->source
            : throw new LogicException('This data source is read-only.');
    }

    private static function asset(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__).'/resources/'.$file);
    }
}
