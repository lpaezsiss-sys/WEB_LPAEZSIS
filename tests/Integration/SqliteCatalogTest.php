<?php
declare(strict_types=1);

namespace Lpaezsis\Tests\Integration;

use Lpaezsis\Support\ProductQuery;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Integración ligera: ProductQuery contra SQLite en memoria
 * (mismo shape de joins/filtros que MySQL de producción).
 */
final class SqliteCatalogTest extends TestCase
{
    /** @var PDO */
    private $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY, slug TEXT, name TEXT
             );
             CREATE TABLE brands (
                id INTEGER PRIMARY KEY, slug TEXT, name TEXT
             );
             CREATE TABLE products (
                id INTEGER PRIMARY KEY,
                category_id INTEGER,
                brand_id INTEGER,
                slug TEXT,
                name TEXT,
                description TEXT,
                seo_title TEXT,
                tipo TEXT,
                is_active INTEGER,
                is_featured INTEGER,
                sort_order INTEGER
             );'
        );
        $this->pdo->exec("INSERT INTO categories VALUES (1, 'secado', 'Secado')");
        $this->pdo->exec("INSERT INTO brands VALUES (1, 'sonic-air-systems', 'Sonic')");
        $this->pdo->exec("INSERT INTO brands VALUES (2, 'lyc', 'LYC')");
        $this->pdo->exec(
            "INSERT INTO products VALUES
             (1, 1, 1, 'secador-a', 'Secador A', 'desc', '', 'equipo', 1, 1, 10),
             (2, 1, 1, 'impeller-x', 'Impeller X', 'spare', '', 'repuesto', 1, 0, 20),
             (3, 1, 2, 'hidden', 'Hidden', '', '', 'equipo', 0, 0, 30)"
        );
    }

    public function testFetchActiveEquiposByBrandSlug(): void
    {
        $rows = ProductQuery::fetchList($this->pdo, [
            'tipo' => 'equipo',
            'brand' => 'sonic-air-systems',
        ]);
        $this->assertCount(1, $rows);
        $this->assertSame('secador-a', $rows[0]['slug']);
        $this->assertSame('Sonic', $rows[0]['brand_name']);
    }

    public function testFetchRepuestosWithSearch(): void
    {
        $rows = ProductQuery::fetchList($this->pdo, [
            'tipo' => 'repuesto',
            'q' => 'impeller',
        ]);
        $this->assertCount(1, $rows);
        $this->assertSame('Impeller X', $rows[0]['name']);
    }

    public function testFetchBySlugIgnoresInactive(): void
    {
        $this->assertNotNull(ProductQuery::fetchBySlug($this->pdo, 'secador-a'));
        $this->assertNull(ProductQuery::fetchBySlug($this->pdo, 'hidden'));
        $this->assertNull(ProductQuery::fetchBySlug($this->pdo, 'no-existe'));
    }

    public function testFeaturedFilter(): void
    {
        $rows = ProductQuery::fetchList($this->pdo, ['featured' => true]);
        $this->assertCount(1, $rows);
        $this->assertSame('secador-a', $rows[0]['slug']);
    }
}
