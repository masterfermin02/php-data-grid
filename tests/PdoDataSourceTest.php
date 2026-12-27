<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Tests;

use InvalidArgumentException;
use LogicException;
use Masterfermin02\DataGrid\Criteria;
use Masterfermin02\DataGrid\DataSource\PdoDataSource;
use Masterfermin02\DataGrid\Filter;
use Masterfermin02\DataGrid\FilterOperator;
use Masterfermin02\DataGrid\Reference;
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
        $this->pdo->exec('CREATE TABLE dg_people (id INTEGER PRIMARY KEY, team INTEGER, name VARCHAR(100), age INTEGER, joined TIMESTAMP NULL)');
        $this->pdo->exec("INSERT INTO dg_people VALUES (1, 1, 'Ana', 30, '2026-01-01 10:00:00'), (2, 1, '100% Luis', 25, '2026-01-15 10:00:00'),
            (3, 2, 'Eva', 30, '2026-01-31 23:59:00'), (4, 2, 'snake_case', 41, NULL)");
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
    public function it_combines_filters_with_the_search_and_the_scope(): void
    {
        $source = new PdoDataSource($this->pdo, 'dg_people');
        $filter = static fn (string $column, FilterOperator $operator, string|int|float $value): Criteria => new Criteria(filters: [new Filter($column, $operator, $value)]);

        self::assertSame([1, 2], $this->ids($source, $filter('team', FilterOperator::Equals, '1')));
        self::assertSame([1, 3, 4], $this->ids($source, $filter('age', FilterOperator::AtLeast, 25.5)));
        self::assertSame([2], $this->ids($source, $filter('age', FilterOperator::AtMost, 25)));
        self::assertSame([], $this->ids($source, $filter('age', FilterOperator::AtLeast, 1e40)));
        self::assertSame([2], $this->ids($source, $filter('name', FilterOperator::Contains, '%')));
        self::assertSame([1, 2, 3], $this->ids($source, $filter('joined', FilterOperator::Before, '2026-02-01')));
        self::assertSame([3], $this->ids($source, new Criteria('a', ['name'], filters: [
            new Filter('age', FilterOperator::AtLeast, 30),
            new Filter('team', FilterOperator::Equals, '2'),
            new Filter('joined', FilterOperator::AtLeast, '2026-01-31'),
        ])));
        self::assertSame(0, (new PdoDataSource($this->pdo, 'dg_people', scope: ['team' => 1]))->count($filter('team', FilterOperator::Equals, '2')));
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

    #[Test]
    public function it_looks_up_searches_and_sorts_by_another_table(): void
    {
        $this->pdo->exec('DROP TABLE IF EXISTS dg_teams');
        $this->pdo->exec('CREATE TABLE dg_teams (id INTEGER PRIMARY KEY, owner INTEGER, name VARCHAR(100), age INTEGER)');
        $this->pdo->exec("INSERT INTO dg_teams VALUES (1, 7, 'Zorros', 1), (2, 7, 'Aves', 1), (3, 8, 'Ajenos', 1)");
        $source = new PdoDataSource($this->pdo, 'dg_people');
        $teams = new Reference('dg_teams', 'name', scope: ['owner' => 7]);

        self::assertSame([2 => 'Aves', 1 => 'Zorros'], $source->referenceLabels($teams));
        self::assertSame([1 => 'Zorros'], $source->referenceLabels($teams, [1, 3]));
        self::assertSame([], $source->referenceLabels($teams, []));

        $sorted = new Criteria(sort: 'team', references: ['team' => $teams]);
        self::assertSame([3, 4, 1, 2], $this->ids($source, $sorted));
        self::assertSame([3, 4], $this->ids($source, new Criteria('AVE', ['team'], 'team', references: ['team' => $teams])));
        self::assertSame([], $this->ids($source, new Criteria('Ajenos', ['team'], references: ['team' => $teams])));
        self::assertSame([2], $this->ids(
            new PdoDataSource($this->pdo, 'dg_people', scope: ['age' => 25]),
            new Criteria('zor', ['name', 'team'], 'team', filters: [new Filter('team', FilterOperator::Equals, '1')], references: ['team' => $teams]),
        ));

        // A table can refer to itself.
        self::assertSame([3, 4, 1, 2], $this->ids($source, new Criteria(sort: 'team', descending: true, references: ['team' => new Reference('dg_people', 'id')])));
    }

    #[Test]
    public function a_failed_transaction_leaves_nothing_behind(): void
    {
        $source = new PdoDataSource($this->pdo, 'dg_people');

        try {
            $source->transaction(function () use ($source): void {
                $source->delete('1');

                throw new LogicException;
            });
        } catch (LogicException) {
        }

        self::assertNotNull($source->find('1'));
        self::assertFalse($this->pdo->inTransaction());
        $source->transaction(fn () => $source->delete('1'));
        self::assertNull($source->find('1'));
    }

    /**
     * @return list<int>
     */
    private function ids(PdoDataSource $source, Criteria $criteria): array
    {
        return array_map(static fn (array $row): int => is_numeric($row['id']) ? (int) $row['id'] : 0, $source->fetch($criteria));
    }
}
