<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Tests\Laravel;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Masterfermin02\DataGrid\Column;
use Masterfermin02\DataGrid\ColumnType;
use Masterfermin02\DataGrid\DataGrid;
use Masterfermin02\DataGrid\DataSource\ArrayDataSource;
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use Masterfermin02\DataGrid\Laravel\GridPage;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;

final class GridPageTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        config()->set([
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'database.default' => 'testing',
            'session.driver' => 'array',
            'view.paths' => [__DIR__.'/views'],
        ]);
        // Laravel skips its CSRF check in unit tests. Here it has to run.
        $app->instance('env', 'local');
    }

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, notes TEXT)');
        DB::table('customers')->insert(['id' => 1, 'name' => 'Ana & Co', 'notes' => 'VIP']);

        Route::middleware('web')->match(['get', 'post'], '/customers', fn (): GridPage => GridPage::make('customers', [
            'title' => 'A & B',
            'grid' => $this->grid('customers'),
            'other' => $this->grid('archive'),
        ]));
        Route::get('/report', static fn (): GridPage => GridPage::make('customers', [
            'title' => 'Report',
            'grid' => DataGrid::make('report', new ArrayDataSource([['id' => 1, 'name' => 'Row']]))->columns(Column::make('name')),
        ]));
    }

    #[Test]
    public function it_shows_the_view_with_its_grids(): void
    {
        $this->get('/customers')
            ->assertOk()
            ->assertSee('<h1>A &amp; B</h1>', false)
            ->assertSee('id="dg-customers"', false)
            ->assertSee('id="dg-archive"', false)
            ->assertSee('Ana &amp; Co', false);
    }

    #[Test]
    public function its_own_forms_pass_the_csrf_check_of_laravel(): void
    {
        $html = (string) $this->get('/customers?tab=&customers[new]=1')->assertOk()->getContent();
        $form = substr($html, (int) strpos($html, '<form class="dg-form"'));
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)"/', substr($form, 0, (int) strpos($form, '</form>')), $fields);
        parse_str(http_build_query(array_combine($fields[1], $fields[2])), $post);
        $post = array_replace_recursive($post, ['customers' => ['data' => ['name' => 'Luis', 'notes' => '']]]);

        $this->post('/customers?tab=', $post)->assertStatus(303)
            ->assertHeader('Location', '/customers?tab=&customers%5Bnotice%5D=saved');
        $this->assertDatabaseHas('customers', ['name' => 'Luis']);
    }

    #[Test]
    public function laravel_rejects_a_form_without_its_token(): void
    {
        $this->post('/customers', ['customers' => ['action' => 'delete', 'key' => '1']])->assertStatus(419);
        $this->assertDatabaseCount('customers', 1);
    }

    #[Test]
    public function the_grid_checks_the_token_even_if_the_route_does_not(): void
    {
        $this->withSession(['_token' => 'good'])
            ->post('/customers', ['_token' => 'good', 'customers' => ['action' => 'delete', 'key' => '1', 'token' => 'bad']])
            ->assertOk()
            ->assertSee('role="alert"', false);
        $this->assertDatabaseCount('customers', 1);
    }

    #[Test]
    public function an_emptied_field_is_saved_and_an_emptied_required_field_is_rejected(): void
    {
        $this->submit(['action' => 'update', 'key' => '1', 'data' => ['name' => 'Ana', 'notes' => '']])->assertStatus(303);
        self::assertSame('Ana', DB::table('customers')->value('name'));
        self::assertEmpty(DB::table('customers')->value('notes'));

        $this->submit(['action' => 'update', 'key' => '1', 'data' => ['name' => '', 'notes' => 'x']])
            ->assertOk()
            ->assertSee('aria-invalid', false);
        self::assertSame('Ana', DB::table('customers')->value('name'));
    }

    #[Test]
    public function every_grid_on_the_page_handles_its_own_forms(): void
    {
        $this->submit(['action' => 'delete', 'key' => '1'], 'archive')
            ->assertHeader('Location', '/customers?archive%5Bnotice%5D=deleted');
        $this->assertDatabaseCount('customers', 0);
    }

    #[Test]
    public function it_streams_exports(): void
    {
        $response = $this->get('/customers?customers[export]=csv')->assertOk()->assertDownload('customers.csv');

        self::assertStringContainsString('Ana & Co', $response->streamedContent());
    }

    #[Test]
    public function a_read_only_grid_needs_no_session(): void
    {
        $this->get('/report')->assertOk()->assertSee('Row');
    }

    #[Test]
    public function links_work_in_a_subfolder_and_never_leave_the_site(): void
    {
        $server = ['SCRIPT_NAME' => '/shop/index.php', 'SCRIPT_FILENAME' => '/var/www/shop/index.php'];
        $request = Request::create('/shop/customers', server: $server);
        $html = (string) $this->app?->make(Kernel::class)->handle($request)->getContent();
        self::assertStringContainsString('action="/shop/customers"', $html);

        $request = Request::create('/');
        $request->server->set('REQUEST_URI', '//evil.example/customers');
        $html = (string) GridPage::make('customers', ['title' => '', 'grid' => $this->grid('customers')->allowEdit(false)->allowDelete(false)->allowCreate(false)])
            ->toResponse($request)->getContent();
        self::assertStringNotContainsString('"//evil', $html);
        self::assertStringContainsString('action="/evil.example/customers"', $html);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return TestResponse<Response>
     */
    private function submit(array $input, string $grid = 'customers'): TestResponse
    {
        return $this->withSession(['_token' => 'good'])
            ->post('/customers', ['_token' => 'good', $grid => ['token' => 'good', ...$input]]);
    }

    private function grid(string $id): DataGrid
    {
        return DataGrid::make($id, new PdoDataSource(DB::connection()->getPdo(), 'customers'))
            ->columns(
                Column::make('name')->sortable()->searchable()->editable()->required(),
                Column::make('notes')->type(ColumnType::LongText)->editable(),
            )
            ->allowCreate()
            ->allowEdit()
            ->allowDelete()
            ->exportable();
    }
}
