<?php
declare(strict_types=1);

namespace Lpaezsis\Tests\Unit;

use Lpaezsis\Support\ProductQuery;
use PHPUnit\Framework\TestCase;

final class ProductQueryTest extends TestCase
{
    public function testBuildListActiveFeaturedTipoBrandSlug(): void
    {
        $built = ProductQuery::buildList([
            'featured' => true,
            'tipo' => 'equipo',
            'brand' => 'sonic-air-systems',
        ]);
        $this->assertStringContainsString('FROM products p', $built['sql']);
        $this->assertStringContainsString('p.is_active = 1', $built['sql']);
        $this->assertStringContainsString('p.is_featured = 1', $built['sql']);
        $this->assertStringContainsString('p.tipo = ?', $built['sql']);
        $this->assertStringContainsString('b.slug = ?', $built['sql']);
        $this->assertSame(['equipo', 'sonic-air-systems'], $built['params']);
    }

    public function testBuildListBrandIdAndSearch(): void
    {
        $built = ProductQuery::buildList([
            'tipo' => 'repuesto',
            'brand' => '12',
            'q' => 'impeller',
        ]);
        $this->assertStringContainsString('p.brand_id = ?', $built['sql']);
        $this->assertStringContainsString('p.name LIKE ?', $built['sql']);
        $this->assertSame(12, $built['params'][1]);
        $this->assertSame('%impeller%', $built['params'][2]);
        $this->assertCount(6, $built['params']); // tipo + brand + 4 likes
    }

    public function testAdminListWithoutActiveFilterIncludesIndustria(): void
    {
        $built = ProductQuery::buildList([
            'activeOnly' => false,
            'withIndustria' => true,
            'tipo' => 'equipo',
        ]);
        $this->assertStringContainsString('industria_slug', $built['sql']);
        $this->assertStringContainsString('LEFT JOIN industrias', $built['sql']);
        $this->assertStringNotContainsString('p.is_active = 1', $built['sql']);
        $this->assertSame(['equipo'], $built['params']);
    }

    public function testRejectsUnsafeOrderBy(): void
    {
        $built = ProductQuery::buildList([
            'orderBy' => 'p.id; DROP TABLE products',
        ]);
        $this->assertStringContainsString('ORDER BY p.sort_order, p.name', $built['sql']);
        $this->assertStringNotContainsString('DROP TABLE', $built['sql']);
    }

    public function testBaseSelectWithoutIndustria(): void
    {
        $sql = ProductQuery::baseSelect(false);
        $this->assertStringContainsString('brand_slug', $sql);
        $this->assertStringNotContainsString('industrias', $sql);
    }
}
