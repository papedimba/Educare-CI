<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Auth\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    public function testAcceptsLongPassphrase(): void
    {
        $this->assertSame([], (new PasswordPolicy())->validate('Cheval-Agrafeuse-Pluie-47', 'a@b.ci'));
    }

    #[DataProvider('bad')]
    public function testRejects(string $pwd, string $email): void
    {
        $this->assertNotSame([], (new PasswordPolicy())->validate($pwd, $email));
    }

    public static function bad(): array
    {
        return [
            'trop court' => ['Abc1!xyz', 'a@b.ci'],
            'courant' => ['Password123456', 'a@b.ci'],
            'répétitif' => ['aaaaaaaaaaaaaa', 'a@b.ci'],
            'contient identifiant' => ['xx-marie.kouassi-xx-99', 'marie.kouassi@educare.ci'],
            'educare' => ['educare-educare-2026', 'a@b.ci'],
        ];
    }
}
