<?php

declare(strict_types=1);

namespace Demo;

use PDO;

final class Database
{
    public static function connect(): PDO
    {
        $isNew = ! is_file(self::file());
        $pdo = self::open(self::file());

        if ($isNew) {
            self::seed($pdo);
        }

        return $pdo;
    }

    public static function file(): string
    {
        return dirname(__DIR__).'/storage/'.basename(getenv('DEMO_DB') ?: 'shop.sqlite');
    }

    public static function open(string $file, bool $readOnly = false): PDO
    {
        $pdo = new PDO('sqlite:'.$file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        if ($readOnly) {
            $pdo->exec('PRAGMA query_only = ON');
        }

        return $pdo;
    }

    private static function seed(PDO $pdo): void
    {
        $pdo->beginTransaction();
        $pdo->exec('CREATE TABLE products (
            id INTEGER PRIMARY KEY, name TEXT NOT NULL, category TEXT, price NUMERIC,
            active INTEGER, available_at TEXT, supplier_id INTEGER, notes TEXT
        )');
        $pdo->exec('CREATE TABLE suppliers (id INTEGER PRIMARY KEY, store_id INTEGER NOT NULL, name TEXT NOT NULL)');
        // The last one belongs to another store: the grid must not show or accept it.
        $pdo->exec("INSERT INTO suppliers (store_id, name) VALUES (1, 'Hilos del Sur'), (1, 'Casa Brisa'), (1, 'Andes & Cía'), (2, 'Ajeno')");
        $pdo->exec('CREATE TABLE orders (
            id INTEGER PRIMARY KEY, store_id INTEGER NOT NULL, customer TEXT NOT NULL,
            email TEXT, status TEXT, total NUMERIC, created_at TEXT
        )');

        $product = $pdo->prepare('INSERT INTO products (name, category, price, active, available_at, supplier_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $names = ['Café molido', 'Taza de barro', 'Camiseta', 'Cuaderno', 'Lámpara', 'Mochila'];
        $categories = ['comida', 'hogar', 'ropa', 'oficina', 'hogar', 'ropa'];

        for ($i = 0; $i < 48; $i++) {
            $product->execute([
                $names[$i % 6].' '.($i + 1), $categories[$i % 6], (500 + $i * 731 % 9000) / 100,
                $i % 4 === 0 ? 0 : 1, date('Y-m-d', strtotime('2026-01-01') + $i * 86400 * 5), $i % 3 + 1, null,
            ]);
        }

        // Rows that would break a careless grid.
        $product->execute(['<script>alert("XSS")</script>', 'hogar', 1, 1, null, null, 'Debe verse como texto']);
        $product->execute(['=1+1', 'oficina', 1, 1, null, null, 'En el CSV debe llevar un apóstrofo delante']);
        $product->execute(['100% algodón_orgánico', 'ropa', 25, 1, null, null, 'Busca % o _']);

        $order = $pdo->prepare('INSERT INTO orders (store_id, customer, email, status, total, created_at) VALUES (?, ?, ?, ?, ?, ?)');

        for ($i = 0; $i < 60; $i++) {
            $order->execute([
                $i % 2 + 1, 'Cliente '.($i + 1), 'cliente'.($i + 1).'@example.com',
                ['draft', 'paid', 'shipped'][$i % 3], (1500 + $i * 977 % 20000) / 100,
                date('Y-m-d H:i:s', strtotime('2026-06-01 09:00') + $i * 40000),
            ]);
        }

        $pdo->commit();
    }
}
