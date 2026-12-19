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

    public function testPhase3GrantsLeastPrivilege(): void
    {
        $has = fn (string $role, string $perm): bool => (int) $this->db->value(
            'SELECT COUNT(*) FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.code = ? AND p.code = ?',
            [$role, $perm]
        ) > 0;
        $this->assertTrue($has('psychologue', 'clinical.view'));
        $this->assertTrue($has('infirmier', 'clinical.medical.write'));
        $this->assertTrue($has('directeur_antenne', 'clinical.supervise'));
        // aucune lecture médicale ni clinique pour l'administratif, la finance, le transport, la restauration
        foreach (['secretaire', 'administrateur', 'comptable', 'caissier', 'responsable_transport', 'responsable_restauration'] as $role) {
            foreach (['clinical.view', 'clinical.assess', 'clinical.supervise', 'clinical.medical.view', 'clinical.breakglass'] as $perm) {
                $this->assertFalse($has($role, $perm), "$role ne doit pas détenir $perm");
            }
        }
        // le dossier médical n'est ouvert qu'à l'infirmerie, au psychologue et au DG (motif obligatoire)
        $this->assertSame(['directeur_general', 'infirmier', 'psychologue', 'super_admin'], array_column($this->db->all(
            "SELECT r.code FROM roles r JOIN role_permissions rp ON rp.role_id = r.id JOIN permissions p ON p.id = rp.permission_id WHERE p.code = 'clinical.medical.view' ORDER BY r.code"
        ), 'code'));
        // 2FA : obligatoire seulement pour les rôles validés en Phase 1 ; facultative pour le reste du personnel de suivi
        foreach (['psychologue', 'infirmier', 'directeur_antenne'] as $role) {
            $this->assertSame(1, (int) $this->db->value('SELECT requires_mfa FROM roles WHERE code = ?', [$role]), $role);
        }
        foreach (['orthophoniste', 'enseignant', 'educateur_specialise', 'responsable_pedagogique', 'psychomotricien', 'ergotherapeute', 'kinesitherapeute'] as $role) {
            $this->assertSame(0, (int) $this->db->value('SELECT requires_mfa FROM roles WHERE code = ?', [$role]), $role);
        }
    }

    public function testPhase3bGrantsLeastPrivilege(): void
    {
        $holders = fn (string $perm): array => array_column($this->db->all(
            'SELECT r.code FROM roles r JOIN role_permissions rp ON rp.role_id = r.id JOIN permissions p ON p.id = rp.permission_id WHERE p.code = ? ORDER BY r.code',
            [$perm]
        ), 'code');
        // notes/bulletins : jamais le secrétariat, l'administratif, la finance ni les thérapeutes
        $this->assertSame(['directeur_antenne', 'directeur_general', 'responsable_pedagogique', 'super_admin'], $holders('school.read_all'));
        $this->assertSame(['directeur_antenne', 'responsable_pedagogique', 'super_admin'], $holders('school.report.publish'));
        $this->assertSame(['directeur_antenne', 'responsable_pedagogique', 'super_admin'], $holders('school.grade_all'));
        $this->assertSame(['enseignant', 'super_admin'], $holders('school.grade'));
        // décision sur les congés : direction et administration seulement
        $this->assertSame(['administrateur', 'directeur_antenne', 'responsable_pedagogique', 'super_admin'], $holders('leaves.manage'));
        // modèles d'évaluation : psychologue et responsable pédagogique
        $this->assertSame(['psychologue', 'responsable_pedagogique', 'super_admin'], $holders('assessment.templates.manage'));
        // chaque personnel peut demander un congé
        foreach (['orthophoniste', 'enseignant', 'comptable', 'caissier'] as $role) {
            $this->assertContains($role, $holders('leaves.request'));
        }
    }
}
