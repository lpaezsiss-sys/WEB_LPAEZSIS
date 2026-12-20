<?php
declare(strict_types=1);

namespace Lpaezsis\Tests\Unit;

use Lpaezsis\Support\Cast;
use PHPUnit\Framework\TestCase;

final class CastTest extends TestCase
{
    public function testStrTrimsScalarsAndRejectsArrays(): void
    {
        $this->assertSame('hola', Cast::str('  hola  '));
        $this->assertSame('', Cast::str(null));
        $this->assertSame('fallback', Cast::str(['x'], 'fallback'));
        $this->assertSame('1', Cast::str(true));
        $this->assertSame('0', Cast::str(false));
        $this->assertSame('42', Cast::str(42));
    }

    public function testIntFromNumericStrings(): void
    {
        $this->assertSame(7, Cast::int('7'));
        $this->assertSame(0, Cast::int('abc', 0));
        $this->assertSame(3, Cast::int(['no'], 3));
        $this->assertSame(5, Cast::int(5.9));
        $this->assertSame(0, Cast::int(true, 0));
    }

    public function testBoolTruthy(): void
    {
        $this->assertTrue(Cast::bool('1'));
        $this->assertTrue(Cast::bool('true'));
        $this->assertTrue(Cast::bool('YES'));
        $this->assertTrue(Cast::bool('on'));
        $this->assertFalse(Cast::bool('0'));
        $this->assertFalse(Cast::bool(''));
        $this->assertTrue(Cast::bool(null, true));
        $this->assertFalse(Cast::bool(['x']));
    }

    public function testArr(): void
    {
        $this->assertSame([1, 2], Cast::arr([1, 2]));
        $this->assertSame([], Cast::arr('nope'));
        $this->assertSame([], Cast::arr(null));
    }
}
