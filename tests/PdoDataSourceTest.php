<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Tests;

use InvalidArgumentException;
use Masterfermin02\DataGrid\Criteria;
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Uses SQLite in memory by default. Set DB_DSN, DB_USER and DB_PASSWORD to run on another database.
 */
final class PdoDataSourceTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO(
            getenv('DB_DSN') ?: 'sqlite::memory:',
            getenv('DB_USER') ?: null,
            getenv('DB_PASSWORD') ?: null,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->pdo->exec('DROP TABLE IF EXISTS dg_people');
        $this->pdo->exec('CREATE TABLE dg_people (id INTEGER PRIMARY KEY, team INTEGER, name VARCHAR(100), age INTEGER)');
        $this->pdo->exec("INSERT INTO dg_people VALUES (1, 1, 'Ana', 30), (2, 1, '100% Luis', 25), (3, 2, 'Eva', 30), (4, 2, 'snake_case', 41)");
    }

    #[Test]
    public function it_sorts_and_slices_with_a_stable_order(): void
    {
        $source = new PdoDataSource($this->pdo, 'dg_people');

        self::assertSame([4, 1, 3, 2], $this->ids($source, new Criteria(sort: 'age', descending: true)));
        self::assertSame([1, 3], $this->ids($source, new Criteria(sort: 'age', descending: true, limit: 2, offset: 1)));
    }

    #[Test]
    public function it_searches_case_insensitively_and_treats_wildcards_as_text(): void
    {
        $source = new PdoDataSource($this->pdo, 'dg_people');

        self::assertSame([1], $this->ids($source, new Criteria('ANA', ['name'])));
        self::assertSame([2], $this->ids($source, new Criteria('%', ['name'])));
        self::assertSame([4], $this->ids($source, new Criteria('_', ['name'])));
        self::assertSame([4], $this->ids($source, new Criteria('41', ['name', 'age'])));
        self::assertSame(0, $source->count(new Criteria("' OR 1=1 --", ['name'])));
    }

    #[Test]
    public function the_scope_limits_every_read_and_write(): void
    {
        $source = new PdoDataSource($this->pdo, 'dg_people', scope: ['team' => 1]);

        self::assertSame(2, $source->count(new Criteria));
        self::assertNull($source->find('3'));

        $source->update('3', ['name' => 'Hacked']);
        $source->delete('4');
        $source->update('1', ['name' => 'Ana María', 'team' => 2]);
        $source->insert(['id' => 5, 'name' => 'Nuevo', 'team' => 2]);

        $all = new PdoDataSource($this->pdo, 'dg_people');
        self::assertSame('Eva', $all->find('3')['name'] ?? null);
        self::assertNotNull($all->find('4'));
        self::assertSame('Ana María', $source->find('1')['name'] ?? null);
        self::assertSame('Nuevo', $source->find('5')['name'] ?? null);
    }

    #[Test]
    public function it_rejects_unsafe_identifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new PdoDataSource($this->pdo, 'dg_people; DROP TABLE dg_people'))->count(new Criteria);
    }

    /**
     * @return list<int>
     */
    private function ids(PdoDataSource $source, Criteria $criteria): array
    {
        return array_map(static fn (array $row): int => is_numeric($row['id']) ? (int) $row['id'] : 0, $source->fetch($criteria));
    }
}
