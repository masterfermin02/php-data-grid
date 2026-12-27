<?php

declare(strict_types=1);

use Demo\Database;
use Demo\Visitor;
use Masterfermin02\DataGrid\Column;
use Masterfermin02\DataGrid\ColumnType;
use Masterfermin02\DataGrid\DataGrid;
use Masterfermin02\DataGrid\DataSource\ArrayDataSource;
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use Masterfermin02\DataGrid\Rendering\Labels;

require __DIR__.'/../vendor/autoload.php';

$isPublic = getenv('DEMO_PUBLIC') || is_file(__DIR__.'/../storage/public');
$pdo = $isPublic ? Visitor::connect() : Database::connect();
$money = fn (mixed $value): string => '$'.number_format((float) $value, 2);

$grids = [
    'Productos: agregar, editar, eliminar y exportar' => DataGrid::make('products', new PdoDataSource($pdo, 'products'))
        ->columns(
            Column::make('id', 'ID')->type(ColumnType::Number)->sortable(),
            Column::make('name', 'Nombre')->sortable()->searchable()->editable()->required(),
            Column::make('category', 'Categoría')->sortable()->filterable()->editable()->required()
                ->options(['comida' => 'Comida', 'hogar' => 'Hogar', 'ropa' => 'Ropa', 'oficina' => 'Oficina']),
            Column::make('price', 'Precio')->type(ColumnType::Number)->sortable()->filterable()->editable()->required()->format($money),
            Column::make('active', 'Activo')->type(ColumnType::Boolean)->sortable()->filterable()->editable(),
            Column::make('available_at', 'Disponible')->type(ColumnType::Date)->sortable()->filterable()->editable(),
            Column::make('supplier_id', 'Proveedor')->references('suppliers', 'name', scope: ['store_id' => 1])
                ->sortable()->searchable()->filterable()->editable(),
            Column::make('notes', 'Notas')->type(ColumnType::LongText)->searchable()->editable()->hidden(),
        )
        ->perPage(8)->allowCreate()->allowEdit()->allowDelete()->exportable()->selectable(),

    'Pedidos de la tienda 1: solo se editan y eliminan los borradores' => DataGrid::make('orders', new PdoDataSource($pdo, 'orders', scope: ['store_id' => 1]))
        ->columns(
            Column::make('id', 'ID')->type(ColumnType::Number)->sortable(),
            Column::make('customer', 'Cliente')->sortable()->searchable()->editable()->required(),
            Column::make('email', 'Correo')->type(ColumnType::Email)->searchable()->editable(),
            Column::make('status', 'Estado')->sortable()->editable()->required()
                ->options(['draft' => 'Borrador', 'paid' => 'Pagado', 'shipped' => 'Enviado']),
            Column::make('total', 'Total')->type(ColumnType::Number)->sortable()->format($money),
            Column::make('created_at', 'Creado')->type(ColumnType::DateTime)->sortable(),
        )
        ->perPage(8)->defaultSort('created_at', descending: true)
        ->allowEdit(fn (array $row): bool => $row['status'] === 'draft')
        ->allowDelete(fn (array $row): bool => $row['status'] === 'draft')->selectable(),

    'Extensiones de PHP: datos de un array, solo lectura' => DataGrid::make('extensions', new ArrayDataSource(array_map(
        fn (string $name): array => ['name' => $name, 'version' => phpversion($name) ?: ''],
        get_loaded_extensions(),
    ), 'name'))
        ->columns(
            Column::make('name', 'Extensión')->sortable()->searchable(),
            Column::make('version', 'Versión')->filterable(),
        )
        ->perPage(8)->defaultSort('name'),
];

foreach ($grids as $grid) {
    $grid->labels(Labels::spanish());

    if ($response = $grid->handle()) {
        $response->send();
        exit;
    }
}

// Render before any output, so the session can start.
$sections = array_map(fn (DataGrid $grid): string => $grid->render(), $grids);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Prueba de php-data-grid</title>
    <style>
        :root { color-scheme: light dark; }
        body { max-width: 72rem; margin: 2rem auto; padding: 0 1rem; font-family: system-ui, sans-serif; }
        h2 { margin: 3rem 0 1rem; font-size: 1.2rem; }
    </style>
    <?= DataGrid::styles() ?>
</head>
<body>
    <h1>Prueba de php-data-grid</h1>
    <?php if ($isPublic) { ?>
        <p>
            Cambia lo que quieras: trabajas en una copia que solo ves tú y que se borra una hora después de tu último cambio.
            No escribas datos reales. El código está en <a href="https://github.com/masterfermin02/php-data-grid">GitHub</a>.
        </p>
        <form method="post" action="/"><button name="reset" value="1">Volver a los datos iniciales</button></form>
    <?php } ?>
    <?php foreach ($sections as $title => $html) { ?>
        <h2><?= htmlspecialchars($title) ?></h2>
        <?= $html ?>
    <?php } ?>
    <?= DataGrid::scripts() ?>
</body>
</html>
