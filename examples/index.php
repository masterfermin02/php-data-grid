<?php

declare(strict_types=1);

use Masterfermin02\DataGrid\Column;
use Masterfermin02\DataGrid\ColumnType;
use Masterfermin02\DataGrid\DataGrid;
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use Masterfermin02\DataGrid\Rendering\Labels;

require __DIR__.'/../vendor/autoload.php';

$file = __DIR__.'/demo.sqlite';
$isNew = ! is_file($file);
$pdo = new PDO('sqlite:'.$file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

if ($isNew) {
    $pdo->exec('CREATE TABLE customers (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT, plan TEXT, balance NUMERIC, active INTEGER, joined TEXT
    )');
    $insert = $pdo->prepare('INSERT INTO customers (name, email, plan, balance, active, joined) VALUES (?, ?, ?, ?, ?, ?)');
    $names = ['Ana Peña', 'Luis Gómez', 'María Rosario', 'José Núñez', 'Carla Díaz', 'Pedro Santana', 'Rosa Marte', 'Iván Cruz'];

    for ($i = 0; $i < 64; $i++) {
        $insert->execute([
            $names[$i % 8].' '.($i + 1),
            'customer'.($i + 1).'@example.com',
            ['basic', 'pro', 'team'][$i % 3],
            ($i * 3725 % 90000) / 100,
            $i % 5 === 0 ? 0 : 1,
            date('Y-m-d', strtotime('2025-01-01') + $i * 86400 * 9),
        ]);
    }
}

$grid = DataGrid::make('customers', new PdoDataSource($pdo, 'customers'))
    ->columns(
        Column::make('id', 'ID')->type(ColumnType::Number)->sortable(),
        Column::make('name', 'Nombre')->sortable()->searchable()->editable()->required(),
        Column::make('email', 'Correo')->type(ColumnType::Email)->searchable()->editable(),
        Column::make('plan', 'Plan')->options(['basic' => 'Básico', 'pro' => 'Pro', 'team' => 'Equipo'])->sortable()->filterable()->editable()->required(),
        Column::make('balance', 'Balance')->type(ColumnType::Number)->sortable()->editable()
            ->format(fn (mixed $value): string => '$'.number_format((float) $value, 2)),
        Column::make('active', 'Activo')->type(ColumnType::Boolean)->filterable()->editable(),
        Column::make('joined', 'Ingreso')->type(ColumnType::Date)->sortable()->filterable()->editable(),
    )
    ->perPage(10)
    ->allowCreate()
    ->allowEdit()
    ->allowDelete(fn (array $row): bool => ! $row['active'])
    ->exportable()
    ->selectable()
    ->labels(Labels::spanish());

if ($response = $grid->handle()) {
    $response->send();
    exit;
}

$html = $grid->render(); // before any output, so the session can start
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PHP Data Grid</title>
    <style>
        :root { color-scheme: light dark; }
        body { max-width: 72rem; margin: 2rem auto; padding: 0 1rem; font-family: system-ui, sans-serif; }
    </style>
    <?= DataGrid::styles() ?>
</head>
<body>
    <h1>Clientes</h1>
    <?= $html ?>
    <?= DataGrid::scripts() ?>
</body>
</html>
