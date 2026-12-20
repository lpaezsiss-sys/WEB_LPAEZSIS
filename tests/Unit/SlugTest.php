<?php
declare(strict_types=1);

namespace Lpaezsis\Tests\Unit;

use Lpaezsis\Support\Slug;
use PHPUnit\Framework\TestCase;

final class SlugTest extends TestCase
{
    public function testMakeRemovesAccentsAndPunctuation(): void
    {
        $this->assertSame('secador-de-latas', Slug::make('Secador de Latas'));
        $this->assertSame('nino', Slug::make('Niño'));
        $this->assertSame('item', Slug::make('@@@'));
        $this->assertSame('sonic-air', Slug::make('  Sonic   Air  '));
    }

    public function testUniqueAppendsSuffix(): void
    {
        $taken = ['marca' => true, 'marca-2' => true];
        $slug = Slug::unique('Marca', static function (string $candidate) use (&$taken): bool {
            return isset($taken[$candidate]);
        });
        $this->assertSame('marca-3', $slug);
    }
}
