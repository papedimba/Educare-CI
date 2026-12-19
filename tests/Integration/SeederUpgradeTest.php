<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\TestCase;

/** Les droits Phase 2 sont appliqués une seule fois par base : un retrait manuel n'est pas écrasé. */
final class SeederUpgradeTest extends TestCase
{
    public function testGrantsVersionedAndNotReapplied(): void
    {
        $this->assertTrue((bool) $this->db->value("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.code = 'secretaire' AND p.code = 'children.create'"));
        $this->db->execute("DELETE rp FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.code = 'secretaire' AND p.code = 'children.create'");
        (new \BaseSeeder($this->db))->run();
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.code = 'secretaire' AND p.code = 'children.create'"));
        // super_admin reste synchronisé avec toutes les permissions
        $this->assertSame(
            (int) $this->db->value('SELECT COUNT(*) FROM permissions'),
            (int) $this->db->value("SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.code = 'super_admin'")
        );
    }
}
