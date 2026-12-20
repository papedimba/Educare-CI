<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Env;
use App\Services\Ops\BackupService;
use RuntimeException;
use Tests\TestCase;

/** Phase 6 : sauvegarde chiffrée et RESTAURATION réelle dans une base vide (données fictives). */
final class BackupTest extends TestCase
{
    private string $dir;
    private array $keys;
    private BackupService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/educare_bk_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700, true);
        $this->keys = BackupService::generateKeypair();
        file_put_contents($this->dir . '/backup.pub', $this->keys['public']);
        $this->svc = new BackupService($this->db, $this->dir . '/out', $this->docsDir, $this->dir . '/backup.pub');
    }

    protected function tearDown(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($this->dir);
        parent::tearDown();
    }

    private function target(): \App\Core\Database
    {
        return tests_reset_schema((string) Env::get('DB_NAME_MIG'));
    }

    public function testBackupIsEncryptedAndRestoresIdenticallyIntoEmptyDatabase(): void
    {
        $this->makeAntenne('BK_A');
        $this->db->execute("UPDATE antennes SET name = ? WHERE code = 'BK_A'", ["Antenne d'été \"fictive\" \\ é\n2e ligne"]);
        mkdir($this->docsDir . '/sub', 0700);
        file_put_contents($this->docsDir . '/sub/piece.bin', random_bytes(300000)); // > 1 bloc de chiffrement
        $file = $this->svc->create('20260101-000000');
        $this->assertFileExists($file);
        $raw = (string) file_get_contents($file);
        $this->assertStringNotContainsString('BK_A', $raw, 'rien de lisible dans le fichier');
        $this->assertStringNotContainsString('CREATE TABLE', $raw);
        $this->assertSame(0600, fileperms($file) & 0777);

        $tdb = $this->target();
        $restoredDocs = $this->dir . '/restored-docs';
        $manifest = $this->svc->restore($file, $this->keys['secret'], $tdb->pdo(), $restoredDocs);
        $this->assertGreaterThan(50, $manifest['tables']);

        $tables = $this->db->all("SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'");
        foreach ($tables as $row) {
            $t = (string) $row['t'];
            $this->assertSame((int) $this->db->value("SELECT COUNT(*) FROM `$t`"), (int) $tdb->value("SELECT COUNT(*) FROM `$t`"), "table $t");
        }
        $this->assertSame("Antenne d'été \"fictive\" \\ é\n2e ligne", $tdb->value("SELECT name FROM antennes WHERE code = 'BK_A'"));
        $this->assertSame(
            (int) $this->db->value('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()'),
            (int) $tdb->value('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()'),
            'déclencheurs d\'immuabilité restaurés'
        );
        $this->assertGreaterThanOrEqual(12, (int) $tdb->value('SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = DATABASE()'));
        $this->assertSame(hash_file('sha256', $this->docsDir . '/sub/piece.bin'), hash_file('sha256', $restoredDocs . '/sub/piece.bin'));
    }

    public function testRefusesNonEmptyTargetWrongKeyAndTamperedFile(): void
    {
        $file = $this->svc->create('20260102-000000');
        $notEmpty = $this->db; // la base courante n'est jamais une cible de restauration
        try {
            $this->svc->restore($file, $this->keys['secret'], $notEmpty->pdo(), $this->dir . '/d');
            $this->fail('restauration sur base non vide acceptée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('pas vide', $e->getMessage());
        }
        $other = BackupService::generateKeypair();
        try {
            $this->svc->verify($file, $other['secret']);
            $this->fail('mauvaise clé acceptée');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('incorrecte', $e->getMessage());
        }
        $this->assertArrayHasKey('sha256', $this->svc->verify($file, $this->keys['secret']));
        $bytes = (string) file_get_contents($file);
        file_put_contents($file, substr_replace($bytes, chr(ord($bytes[2000]) ^ 1), 2000, 1));
        $this->expectException(RuntimeException::class);
        $this->svc->verify($file, $this->keys['secret']);
    }

    public function testTruncatedBackupIsRejected(): void
    {
        $file = $this->svc->create('20260103-000000');
        $bytes = (string) file_get_contents($file);
        file_put_contents($file, substr($bytes, 0, (int) (strlen($bytes) * 0.6)));
        $this->expectException(\Throwable::class);
        $this->svc->verify($file, $this->keys['secret']);
    }

    public function testRotationKeepsDailyWeeklyMonthly(): void
    {
        @mkdir($this->dir . '/out', 0750, true);
        $day = new \DateTimeImmutable('2026-06-30');
        for ($i = 0; $i < 140; $i++) {
            touch($this->dir . '/out/educare-' . $day->modify("-$i day")->format('Ymd') . '-023000.ecbk');
        }
        $this->svc->rotate();
        $left = array_map('basename', glob($this->dir . '/out/educare-*.ecbk'));
        $this->assertContains('educare-20260630-023000.ecbk', $left);
        $this->assertContains('educare-20260624-023000.ecbk', $left, '7 quotidiennes');
        $this->assertNotContains('educare-20260620-023000.ecbk', $left, 'un samedi de plus de 7 j non conservé');
        $this->assertContains('educare-20260607-023000.ecbk', $left, 'dimanche conservé (hebdo)');
        $this->assertContains('educare-20260301-023000.ecbk', $left, '1er du mois conservé (mensuel)');
        $this->assertLessThan(30, count($left));
    }
}
