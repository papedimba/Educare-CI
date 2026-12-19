<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Env;
use App\Core\Migrator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MigratorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/mig_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testAppliesInOrderOnceAndDetectsTampering(): void
    {
        $db = tests_reset_schema((string) Env::get('DB_NAME_MIG'));
        file_put_contents($this->dir . '/0001_a.sql', "-- commentaire\nCREATE TABLE a (id INT PRIMARY KEY);\nCREATE TABLE b (id INT PRIMARY KEY);\n");
        file_put_contents($this->dir . '/0002_c.sql', "CREATE TABLE c (id INT PRIMARY KEY);\n");
        $m = new Migrator($db, $this->dir);

        $this->assertSame(['0001_a', '0002_c'], $m->migrate());
        $this->assertSame([], $m->migrate(), 'idempotent');
        $this->assertSame(3, (int) $db->value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('a','b','c')"));

        file_put_contents($this->dir . '/0001_a.sql', "CREATE TABLE a (id INT PRIMARY KEY, x INT);\n");
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('modifiée');
        $m->migrate();
    }

    public function testRealMigrationsApplyOnEmptyDatabase(): void
    {
        $db = tests_reset_schema((string) Env::get('DB_NAME_MIG'));
        $applied = (new Migrator($db, dirname(__DIR__, 2) . '/database/migrations'))->migrate();
        $this->assertContains('0001_organisation_et_acces', $applied);
        $this->assertSame(1, (int) $db->value("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'audit_logs'"));
    }
}
