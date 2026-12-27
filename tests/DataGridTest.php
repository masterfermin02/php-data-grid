<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Tests;

use LogicException;
use Masterfermin02\DataGrid\Column;
use Masterfermin02\DataGrid\ColumnType;
use Masterfermin02\DataGrid\DataGrid;
use Masterfermin02\DataGrid\DataSource\ArrayDataSource;
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use Masterfermin02\DataGrid\Export\ExportFormat;
use Masterfermin02\DataGrid\Http\Request;
use Masterfermin02\DataGrid\Http\Response;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DataGridTest extends TestCase
{
    private PDO $pdo;

    private PdoDataSource $source;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, born TEXT, active INTEGER, secret TEXT, points NUMERIC)');
        $this->pdo->exec("INSERT INTO users VALUES
            (1, 'Ana', 'ana@example.com', 'admin', '1990-05-01', 1, 's1', 5),
            (2, '<script>x</script>', 'x@example.com', 'user', NULL, 0, 's2', 5),
            (3, '=1+1', 'f@example.com', 'user', NULL, 1, 's3', 5)");
        $this->source = new PdoDataSource($this->pdo, 'users');
    }

    #[Test]
    public function it_escapes_data_and_hides_undeclared_columns(): void
    {
        $html = $this->render($this->grid());

        self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('s1', $html);
    }

    #[Test]
    public function it_searches_sorts_and_paginates_from_the_query(): void
    {
        $grid = $this->grid()->perPage(1);

        self::assertStringContainsString('ana@example.com', $this->render($grid, ['q' => 'ana']));
        self::assertStringContainsString('1–1 of 1', $this->render($grid, ['q' => 'ana']));
        self::assertStringContainsString('f@example.com', $this->render($grid, ['sort' => 'id', 'dir' => 'desc']));
        self::assertStringContainsString('3–3 of 3', $this->render($grid, ['page' => '999']));
        self::assertStringContainsString('1–1 of 3', $this->render($grid, ['page' => '-4', 'sort' => 'secret']));
    }

    #[Test]
    public function it_filters_by_column_and_keeps_the_filter_in_links_and_exports(): void
    {
        $grid = $this->grid()->columns(
            Column::make('id')->type(ColumnType::Number)->sortable()->filterable(),
            Column::make('name')->filterable(),
            Column::make('email'),
            Column::make('role')->options(['admin' => 'Admin', 'user' => 'User'])->filterable(),
            Column::make('born')->type(ColumnType::Date)->filterable(),
            Column::make('active')->type(ColumnType::Boolean)->filterable(),
        );

        foreach ([
            '2' => ['role' => ['is' => 'user']],
            '1' => ['role' => ['is' => 'user'], 'active' => ['is' => '0']],
            '3' => ['id' => ['from' => '1', 'to' => '3']],
        ] as $total => $filter) {
            self::assertStringContainsString("1–{$total} of {$total}", $this->render($grid, ['filter' => $filter]));
        }

        self::assertStringContainsString('1–1 of 1', $this->render($grid, ['filter' => ['born' => ['from' => '1990-05-01', 'to' => '1990-05-01']]]));
        self::assertStringContainsString('1–1 of 1', $this->render($grid, ['filter' => ['name' => ['is' => 'AN']]]));

        $html = $this->render($grid, ['filter' => ['role' => ['is' => 'user']]]);
        self::assertStringContainsString('users%5Bfilter%5D%5Brole%5D%5Bis%5D=user&amp;users%5Bsort%5D=id', $html);
        self::assertStringContainsString('users%5Bfilter%5D%5Brole%5D%5Bis%5D=user&amp;users%5Bexport%5D=csv', $html);

        $csv = $this->body($grid->handle(new Request(query: ['users' => ['export' => 'csv', 'filter' => ['role' => ['is' => 'admin']]]])));
        self::assertStringContainsString('ana@example.com', $csv);
        self::assertStringNotContainsString('f@example.com', $csv);
    }

    #[Test]
    public function it_ignores_filters_that_are_invalid_or_not_offered(): void
    {
        $grid = $this->grid()->columns(
            Column::make('name'),
            Column::make('points')->type(ColumnType::Number)->filterable(),
            Column::make('role')->options(['admin' => 'Admin'])->filterable(),
            Column::make('born')->type(ColumnType::Date)->filterable(),
            Column::make('active')->type(ColumnType::Boolean)->filterable(),
        );

        foreach ([
            'x', ['role' => 'admin'], ['role' => ['is' => ['admin']]], ['role' => ['is' => "' OR 1=1 --"]],
            ['secret' => ['is' => 's1']], ['name' => ['is' => 'Ana']], ['points' => ['from' => '1e999', 'to' => 'x']],
            ['born' => ['from' => '2024-02-31', 'to' => '9999-12-31']], ['born' => ['from' => '0000-01-01']], ['active' => ['is' => '7']],
        ] as $filter) {
            $html = $this->render($grid, ['filter' => $filter]);
            self::assertStringContainsString('1–3 of 3', $html);
            self::assertStringNotContainsString('%5Bfilter%5D', $html);
        }
    }

    #[Test]
    public function it_ignores_malformed_parameters(): void
    {
        self::assertStringContainsString('1–3 of 3', $this->render($this->grid(), ['q' => ['a'], 'sort' => ['b'], 'page' => ['c']]));
    }

    #[Test]
    public function links_keep_the_rest_of_the_page_query(): void
    {
        $grid = $this->grid();
        $grid->handle(new Request(path: '/users', query: ['tab' => 'x', 'users' => ['q' => 'a']]));
        $html = $grid->render();

        self::assertStringContainsString('/users?tab=x&amp;users%5Bq%5D=a', $html);
        self::assertStringContainsString('<input type="hidden" name="tab" value="x">', $html);
    }

    #[Test]
    public function it_creates_updates_and_deletes(): void
    {
        $response = $this->post(['action' => 'create', 'data' => ['name' => ' Eva ', 'email' => 'eva@example.com', 'role' => 'user', 'active' => '1', 'secret' => 'nope']]);
        self::assertSame(303, $response?->status);
        self::assertSame('/users?users%5Bnotice%5D=saved', $response->headers['Location']);
        $row = $this->source->find('4');
        self::assertSame('Eva', $row['name'] ?? null);
        self::assertNull($row['secret'] ?? null);

        $this->post(['action' => 'update', 'key' => '1', 'data' => ['name' => 'Ana B', 'born' => '']]);
        $row = $this->source->find('1');
        self::assertSame('Ana B', $row['name'] ?? null);
        self::assertSame('ana@example.com', $row['email'] ?? null);
        self::assertNull($row['born'] ?? null);

        $this->post(['action' => 'delete', 'key' => '2']);
        self::assertNull($this->source->find('2'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidValues(): iterable
    {
        yield 'empty required' => ['name', ''];
        yield 'bad email' => ['email', 'nope'];
        yield 'option not listed' => ['role', 'root'];
        yield 'impossible date' => ['born', '2024-02-31'];
        yield 'bad boolean' => ['active', '7'];
        yield 'infinite number' => ['points', '1e999'];
    }

    #[Test]
    #[DataProvider('invalidValues')]
    public function it_rejects_invalid_values_and_keeps_the_form_open(string $field, string $value): void
    {
        $before = $this->source->find('1');
        $grid = $this->grid();

        self::assertNull($this->post(['action' => 'update', 'key' => '1', 'data' => [$field => $value]], $grid));
        self::assertSame($before, $this->source->find('1'));
        self::assertStringContainsString("dg-users-{$field}-error", $grid->render());
    }

    #[Test]
    public function it_refuses_writes_without_a_valid_token(): void
    {
        $grid = $this->grid();

        self::assertNull($this->post(['action' => 'delete', 'key' => '1', 'token' => 'bad'], $grid));
        self::assertNotNull($this->source->find('1'));
        self::assertStringContainsString('The form expired', $grid->render());
    }

    #[Test]
    public function row_rules_are_enforced_on_the_server(): void
    {
        $grid = $this->grid()->allowDelete(fn (array $row): bool => $row['role'] !== 'admin')->allowEdit(false)->allowCreate(false);

        self::assertNull($this->post(['action' => 'delete', 'key' => '1'], $grid));
        self::assertNull($this->post(['action' => 'update', 'key' => '1', 'data' => ['name' => 'Z']], $grid));
        self::assertNull($this->post(['action' => 'create', 'data' => ['name' => 'Z', 'role' => 'user']], $grid));
        self::assertSame('Ana', $this->source->find('1')['name'] ?? null);
        self::assertNull($this->source->find('4'));
        self::assertNotNull($this->post(['action' => 'delete', 'key' => '2'], $grid));
    }

    #[Test]
    public function it_exports_the_filtered_rows(): void
    {
        $csv = $this->export(['export' => 'csv', 'q' => 'f@']);
        self::assertStringContainsString("'=1+1", $csv);
        self::assertStringNotContainsString('Ana', $csv);

        $json = json_decode($this->export(['export' => 'json']), true);
        self::assertIsArray($json);
        self::assertCount(3, $json);
        self::assertIsArray($json[0]);
        self::assertArrayNotHasKey('secret', $json[0]);
    }

    #[Test]
    public function exports_are_off_unless_enabled(): void
    {
        $grid = $this->grid()->exportable(ExportFormat::Json);

        self::assertNull($grid->handle(new Request(query: ['users' => ['export' => 'csv']])));
    }

    #[Test]
    public function large_exports_cross_chunks_without_losing_rows(): void
    {
        $rows = array_map(static fn (int $i): array => ['id' => $i], range(1, 1001));
        $grid = DataGrid::make('n', new ArrayDataSource($rows))->columns(Column::make('id'))->exportable();
        $response = $grid->handle(new Request(query: ['n' => ['export' => 'json']]));

        self::assertSame($rows, json_decode($this->body($response), true));
    }

    #[Test]
    public function array_sources_search_and_sort_but_cannot_be_written(): void
    {
        $source = new ArrayDataSource([['id' => 1, 'name' => 'item 10'], ['id' => 2, 'name' => 'Item 9'], ['id' => 3, 'name' => 'other']]);
        $grid = DataGrid::make('a', $source)->columns(Column::make('name')->searchable()->sortable());
        $grid->handle(new Request(query: ['a' => ['q' => 'ITEM', 'sort' => 'name']]));

        self::assertMatchesRegularExpression('/Item 9.*item 10/s', $grid->render());

        $this->expectException(LogicException::class);
        $grid->allowEdit();
    }

    #[Test]
    public function it_shows_exports_filters_and_chooses_rows_of_another_table(): void
    {
        $this->pdo->exec('CREATE TABLE teams (id INTEGER PRIMARY KEY, owner INTEGER, title TEXT)');
        $this->pdo->exec("INSERT INTO teams VALUES (5, 1, '<b>Norte'), (6, 1, 'Sur'), (7, 2, 'Ajeno')");
        $grid = $this->grid()->columns(
            Column::make('name')->editable(),
            Column::make('points', 'Team')->references('teams', 'title', scope: ['owner' => 1])->editable()->filterable(),
        );
        $this->pdo->exec('UPDATE users SET points = 7 WHERE id = 3');

        $html = $this->render($grid);
        self::assertStringContainsString('<td>&lt;b&gt;Norte</td>', $html);
        self::assertStringContainsString('<td>7</td>', $html);
        self::assertStringNotContainsString('Ajeno', $html);
        self::assertStringContainsString('1–2 of 2', $this->render($grid, ['filter' => ['points' => ['is' => '5']]]));
        self::assertStringContainsString('1–3 of 3', $this->render($grid, ['filter' => ['points' => ['is' => '7']]]));

        $form = $this->render($grid, ['edit' => '1']);
        self::assertStringContainsString('<option value="5" selected>&lt;b&gt;Norte</option>', $form);
        self::assertStringNotContainsString('Ajeno', $form);

        self::assertNull($this->post(['action' => 'update', 'key' => '1', 'data' => ['points' => '7']], $grid));
        self::assertEquals(5, $this->source->find('1')['points'] ?? null);
        self::assertNotNull($this->post(['action' => 'update', 'key' => '1', 'data' => ['points' => '6']], $grid));
        self::assertEquals(6, $this->source->find('1')['points'] ?? null);

        $json = json_decode($this->body($grid->handle(new Request(query: ['users' => ['export' => 'json']]))), true);
        self::assertIsArray($json);
        self::assertSame(['Sur', '<b>Norte', 7], array_column($json, 'points'));
    }

    #[Test]
    public function arrays_cannot_refer_to_another_table(): void
    {
        $this->expectException(LogicException::class);

        DataGrid::make('a', new ArrayDataSource([]))->columns(Column::make('team')->references('teams', 'title'));
    }

    #[Test]
    public function selected_rows_are_deleted_only_when_each_one_is_allowed(): void
    {
        $rule = fn (array $row): bool => $row['role'] !== 'admin';
        $grid = $this->grid()->allowDelete($rule)->selectable();
        $delete = ['action' => 'delete-selected', 'keys' => ['1', '2', '2', '99', '', ['3']]];

        self::assertNull($this->post(['token' => 'bad'] + $delete, $grid));
        self::assertNull($this->post($delete, $this->grid()));
        self::assertNull($this->post(['keys' => ['1']] + $delete, $grid));
        self::assertNull($this->post(['keys' => 'x'] + $delete, $grid));
        self::assertStringContainsString('Select at least one record.', $grid->render());
        self::assertNotNull($this->source->find('2'));

        $response = $this->post($delete, $grid);
        self::assertSame('/users?users%5Bnotice%5D=deleted-1-2', $response?->headers['Location'] ?? null);
        self::assertNotNull($this->source->find('1'));
        self::assertNull($this->source->find('2'));
        self::assertNotNull($this->source->find('3'));
        self::assertStringContainsString('Records deleted: 1. Could not be deleted: 2.', $this->render($grid, ['notice' => 'deleted-1-2']));

        $scoped = DataGrid::make('users', new PdoDataSource($this->pdo, 'users', scope: ['role' => 'admin']))
            ->columns(Column::make('name'))->allowDelete()->selectable()->protectWith(new FakeCsrfGuard);
        self::assertNull($this->post(['keys' => ['3']] + $delete, $scoped));
        self::assertNotNull($this->source->find('3'));
    }

    #[Test]
    public function selected_rows_can_be_exported_even_from_an_array(): void
    {
        $source = new ArrayDataSource([['id' => 1, 'secret' => 'a'], ['id' => 2, 'secret' => 'b'], ['id' => 3, 'secret' => 'c']]);
        $grid = DataGrid::make('users', $source)->columns(Column::make('id'))->exportable(ExportFormat::Json)->selectable()->protectWith(new FakeCsrfGuard);

        self::assertSame('[{"id":3},{"id":1}]', $this->body($this->post(['action' => 'export-json', 'keys' => ['3', '9', '1']], $grid)));
        self::assertNull($this->post(['action' => 'export-csv', 'keys' => ['3']], $grid));
        self::assertNull($this->post(['action' => 'delete-selected', 'keys' => ['3']], $grid));
        self::assertStringNotContainsString('delete-selected', $grid->render());
    }

    #[Test]
    public function rows_that_cannot_be_deleted_have_no_checkbox_unless_they_can_be_exported(): void
    {
        $grid = $this->grid()->allowDelete(fn (array $row): bool => $row['role'] !== 'admin')->selectable();

        self::assertSame(3, substr_count($this->render($grid), 'name="users[keys][]"'));
        $columns = DataGrid::make('users', $this->source)->columns(Column::make('id'))->protectWith(new FakeCsrfGuard);
        self::assertStringNotContainsString('type="checkbox"', $this->render($columns->selectable()));
        self::assertSame(2, substr_count($this->render($columns->allowDelete(fn (array $row): bool => $row['role'] !== 'admin')), 'name="users[keys][]"'));
    }

    #[Test]
    public function array_sources_filter_like_databases(): void
    {
        $source = new ArrayDataSource([
            ['id' => 1, 'on' => true, 'price' => 9.5, 'at' => '2026-01-31 23:59:00'],
            ['id' => 2, 'on' => false, 'price' => '10', 'at' => '2026-02-01 00:00:00'],
            ['id' => 3, 'on' => null, 'price' => null, 'at' => null],
        ]);
        $grid = DataGrid::make('a', $source)->exportable()->columns(
            Column::make('id'),
            Column::make('on')->type(ColumnType::Boolean)->filterable()->hidden(),
            Column::make('price')->type(ColumnType::Number)->filterable()->hidden(),
            Column::make('at')->type(ColumnType::DateTime)->filterable()->hidden(),
        );

        foreach ([
            [['on' => ['is' => '0']], [2]],
            [['price' => ['from' => '9.6']], [2]],
            [['price' => ['to' => '9.5']], [1]],
            [['at' => ['to' => '2026-01-31']], [1]],
            [['at' => ['from' => '2026-02-01']], [2]],
        ] as [$filter, $ids]) {
            $json = $this->body($grid->handle(new Request(query: ['a' => ['export' => 'json', 'filter' => $filter]])));
            self::assertSame(array_map(static fn (int $id): array => ['id' => $id], $ids), json_decode($json, true));
        }
    }

    private function grid(): DataGrid
    {
        return DataGrid::make('users', $this->source)
            ->columns(
                Column::make('id')->type(ColumnType::Number)->sortable(),
                Column::make('name')->searchable()->editable()->required(),
                Column::make('email')->type(ColumnType::Email)->searchable()->editable(),
                Column::make('role')->options(['admin' => 'Admin', 'user' => 'User'])->editable()->required(),
                Column::make('born')->type(ColumnType::Date)->editable(),
                Column::make('active')->type(ColumnType::Boolean)->editable(),
                Column::make('points')->type(ColumnType::Number)->editable(),
            )
            ->allowCreate()->allowEdit()->allowDelete()->exportable()
            ->protectWith(new FakeCsrfGuard);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function render(DataGrid $grid, array $state = []): string
    {
        self::assertNull($grid->handle(new Request(query: ['users' => $state])));

        return $grid->render();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function post(array $input, ?DataGrid $grid = null): ?Response
    {
        return ($grid ?? $this->grid())->handle(new Request('POST', '/users', post: ['users' => $input + ['token' => 'good-token']]));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function export(array $state): string
    {
        return $this->body($this->grid()->handle(new Request(query: ['users' => $state])));
    }

    private function body(?Response $response): string
    {
        self::assertNotNull($response?->stream);
        ob_start();
        ($response->stream)();

        return (string) ob_get_clean();
    }
}
