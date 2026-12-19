<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Scope;
use PHPUnit\Framework\TestCase;

final class ScopeTest extends TestCase
{
    public function testAll(): void
    {
        $s = Scope::all();
        $this->assertTrue($s->allows(5));
        $this->assertTrue($s->allows(null));
        $this->assertSame(['1=1', []], $s->sql('x'));
    }

    public function testSome(): void
    {
        $s = Scope::of([2, 3, 3]);
        $this->assertTrue($s->allows(2));
        $this->assertFalse($s->allows(4));
        $this->assertFalse($s->allows(null));
        $this->assertSame(['a.id IN (?,?)', [2, 3]], $s->sql('a.id'));
    }

    public function testNoneMatchesNothing(): void
    {
        $s = Scope::none();
        $this->assertFalse($s->allows(1));
        $this->assertSame(['1=0', []], $s->sql('x'));
    }
}
