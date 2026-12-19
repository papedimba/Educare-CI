<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Validators\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testRules(): void
    {
        $e = Validator::validate(
            ['email' => 'pas-un-email', 'd' => '2026-02-30', 'n' => '-3', 'k' => 'X', 'name' => ''],
            ['email' => 'required|email', 'd' => 'date', 'n' => 'int', 'k' => 'in:A,B', 'name' => 'required']
        );
        $this->assertSame(['email', 'd', 'n', 'k', 'name'], array_keys($e));
    }

    public function testValid(): void
    {
        $this->assertSame([], Validator::validate(['email' => 'a@b.ci', 'd' => '2026-02-28', 'n' => '3', 'k' => 'A'],
            ['email' => 'required|email', 'd' => 'date', 'n' => 'int', 'k' => 'in:A,B']));
    }
}
