<?php
declare(strict_types=1);

namespace Lpaezsis\Tests\Unit;

use Lpaezsis\Support\Http;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    /** @dataProvider pathProvider */
    public function testNormalizeApiPath(string $input, string $expected): void
    {
        $this->assertSame($expected, Http::normalizeApiPath($input));
    }

    public function pathProvider(): array
    {
        return [
            ['', '/api'],
            ['/', '/api'],
            ['api', '/api'],
            ['/api/', '/api'],
            ['/api/productos.php', '/api/productos'],
            ['api/sectores.php', '/api/sectores'],
            ['/api//brands///x', '/api/brands/x'],
            ['\\api\\marcas.php', '/api/marcas'],
            ['health', '/api/health'],
        ];
    }
}
