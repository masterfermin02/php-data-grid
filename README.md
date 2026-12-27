# PHP Data Grid

Search, filter, sort, paginate, edit and export a database table from a few lines of PHP. No framework, no jQuery and no JavaScript build step.

**[Try the live demo](https://php-data-grid.fperdomo.dev)** (in Spanish). You get your own copy of the data, so change anything.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/grid-dark.png">
  <img src="docs/screenshots/grid-light.png" alt="A customers table with search, export and add buttons, sortable columns, edit and delete buttons on each row, and page numbers">
</picture>

- **Sources:** MySQL/MariaDB, PostgreSQL and SQLite through PDO, or plain arrays
- **CRUD:** add, edit and delete, one by one or several at once, with typed validation and per-row permissions
- **Export:** CSV and JSON, streamed in chunks
- **Secure by default:** bound parameters, escaped output, CSRF tokens, CSV formula protection
- **Works without JavaScript:** an optional script (plain browser APIs, no dependencies) avoids full page reloads and confirms deletions
- **Light and dark**, responsive, and themed with a few CSS variables
- **English and Spanish** texts included
- **Laravel** support built in, and optional

## Screenshots

| Editing, with server-side validation | Confirming a deletion |
|---|---|
| ![Edit form with an invalid email marked in red](docs/screenshots/form.png) | ![Dialog asking to confirm a deletion](docs/screenshots/confirm-delete.png) |

<img src="docs/screenshots/mobile.png" alt="The same grid on a phone" width="280">

## Installation

Requires PHP 8.2 or newer.

```bash
composer require masterfermin02/php-data-grid
```

## Usage

```php
use Masterfermin02\DataGrid\{Column, ColumnType, DataGrid};
use Masterfermin02\DataGrid\DataSource\PdoDataSource;

$pdo = new PDO('mysql:host=127.0.0.1;dbname=shop;charset=utf8mb4', $user, $password);

$grid = DataGrid::make('customers', new PdoDataSource($pdo, 'customers'))
    ->columns(
        Column::make('id', 'ID')->sortable(),
        Column::make('name')->sortable()->searchable()->editable()->required(),
        Column::make('email')->type(ColumnType::Email)->searchable()->editable(),
        Column::make('plan')->options(['basic' => 'Basic', 'pro' => 'Pro'])->filterable()->editable(),
    )
    ->perPage(25)
    ->allowCreate()
    ->allowEdit()
    ->allowDelete()
    ->exportable();

// Before any output: saves, redirects and exports happen here.
if ($response = $grid->handle()) {
    $response->send();
    exit;
}

$html = $grid->render();
```

Then, in your page:

```php
<?= DataGrid::styles() ?>
<?= $html ?>
<?= DataGrid::scripts() ?>
```

The CSS and JS files are in `resources/` if you would rather serve them yourself, for example under a strict Content Security Policy.

**The grid does not log users in.** Check that the visitor may see the page before you call `handle()`.

## Columns

| Method | Effect |
|---|---|
| `type(ColumnType::…)` | `Text`, `LongText`, `Number`, `Email`, `Date`, `DateTime`, `Boolean` |
| `options([...])` | Select list; other values are rejected |
| `references('customers', 'name')` | Show and choose a row of another table; see below |
| `sortable()`, `searchable()` | Enable sorting or searching |
| `filterable()` | Offer a filter: a list for options and booleans, a range for numbers and dates, or a text to look for |
| `editable()`, `required()` | Show in the form; make mandatory |
| `hidden()` | Leave out of the table and exports |
| `format(fn ($value, $row) => …)` | Change the displayed text (escaped) |
| `html(fn ($value, $row) => …)` | Print HTML as-is; escape user data yourself |

Only editable columns can be written, whatever the request contains. Exports use the stored values, not the formatted ones, except for `references()`.

## Filters

`filterable()` columns get a control in a panel above the table. They combine with the search, and links and exports keep them.

![Filters by plan, country, active and joined date, with three rows selected](docs/screenshots/filters.png)

## Columns from other tables

When a column stores the key of another table, `references()` shows the name instead, and lets people choose it from a list:

```php
Column::make('customer_id', 'Customer')
    ->references('customers', 'name', scope: ['account_id' => $accountId])
    ->sortable()->searchable()->filterable()->editable();
```

Sorting, searching and exports use the name too. Only rows in the `scope` are offered or accepted. Pass `key:` if the other table's key is not `id`. The form and the filter load the whole list, so this suits hundreds of rows rather than many thousands.

It works with `PdoDataSource`. For arrays, use `options()`.

## Selecting several rows

`selectable()` adds a checkbox to each row, to delete or export the ticked ones together:

```php
$grid->allowDelete()->exportable()->selectable();
```

It offers only what `allowDelete()` and `exportable()` allow. The per-row rules and the scope are checked again for every row: the ones that may not be deleted are left alone, and the message says how many. With PDO, if one deletion fails, none is kept. The selection covers the current page.

## Permissions and scope

Decide row by row who can edit or delete. The rule is checked again on the server when the form arrives:

```php
$grid->allowDelete(fn (array $row): bool => $row['status'] === 'draft');
```

Limit a grid to part of a table. The scope applies to reads, updates, deletes and inserts:

```php
new PdoDataSource($pdo, 'invoices', scope: ['account_id' => $accountId]);
```

## Language

```php
use Masterfermin02\DataGrid\Rendering\Labels;

$grid->labels(Labels::spanish());
$grid->labels(new Labels(add: 'New customer'));
```

## Appearance

Set any of these variables in your own CSS. The grid follows the page's `color-scheme`, so it only turns dark if your page does.

```css
.dg {
    --dg-accent: #0f766e;
    --dg-on-accent: #fff;
    --dg-radius: 4px;
}
```

The full list is at the top of [`resources/datagrid.css`](resources/datagrid.css). It needs a browser from mid-2024 or newer for the colors.

## JavaScript

`DataGrid::scripts()` is optional. When it updates a grid, it fires `datagrid:load` on the new element, so you can set up your own widgets again:

```js
document.addEventListener('datagrid:load', (event) => {
    console.log(event.target.id); // dg-customers
});
```

Without the script everything still works, but deletions are not confirmed first, and there is no checkbox to select the whole page.

## Laravel

Works with Laravel 12 and 13, with nothing else to install or configure. Return a `GridPage` with the name of your view and its data:

```php
use Illuminate\Support\Facades\{DB, Route};
use Masterfermin02\DataGrid\{Column, DataGrid};
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use Masterfermin02\DataGrid\Laravel\GridPage;

// "post" is needed to add, edit and delete.
Route::match(['get', 'post'], '/customers', function () {
    $grid = DataGrid::make('customers', new PdoDataSource(DB::connection()->getPdo(), 'customers'))
        ->columns(
            Column::make('name')->sortable()->searchable()->editable()->required(),
            Column::make('email')->searchable()->editable(),
        )
        ->allowCreate()
        ->allowEdit()
        ->exportable();

    return GridPage::make('customers', ['title' => 'Customers', 'grid' => $grid]);
})->middleware('auth');
```

Print the grid in the Blade view like any other variable:

```blade
@use('Masterfermin02\DataGrid\DataGrid')

{!! DataGrid::styles() !!}

<h1>{{ $title }}</h1>
{{ $grid }}

{!! DataGrid::scripts() !!}
```

`GridPage` takes care of the request, Laravel's CSRF token, redirects and exports, for every grid in the data. Keep the route in `routes/web.php`, because the forms need the session.

The grid works on the table, not on your Eloquent models: it does not fire model events, fill in `created_at` and `updated_at`, or leave out soft-deleted rows (for those, use `scope: ['deleted_at' => null]`).

## Other frameworks

Build a `Request` from your framework's request, and implement `CsrfGuard` to reuse its token. If the framework checks the token itself, implement `NamedCsrfGuard` to also send it in the field it expects:

```php
$grid->protectWith($yourGuard)->handle(new Request($method, $path, $query, $post));
```

Implement `DataSource` (or `WritableDataSource`) for other storage, and `Renderer` for your own markup.

## Demo

Online at [php-data-grid.fperdomo.dev](https://php-data-grid.fperdomo.dev), or on your computer:

```bash
composer install
composer demo   # http://localhost:8080
```

## Development

```bash
composer check   # code style, static analysis and tests
```

The browser tests in `e2e/` cover normal use in Chromium, Firefox and WebKit, use without JavaScript, and attacks (SQL injection, XSS, CSRF, forged requests, CSV formulas). They run on private copies of the project in [`demo/`](demo), on GitHub with every change and locally with Node 22.5+:

```bash
npm --prefix e2e ci
npm --prefix e2e exec playwright install chromium firefox webkit
composer e2e
```

## License

MIT. See [LICENSE.md](LICENSE.md).
