<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\Ops\DemoSeeder;
use Tests\TestCase;

/** Jeu de données d'exemple : cohérent, entièrement fictif, refusé dans une application qui contient déjà des enfants. */
final class DemoSeederTest extends TestCase
{
    public function testSeedsCoherentFictitiousDataThroughTheServices(): void
    {
        $this->makeAntenne('DM_A');
        $this->makeUser('root@dm.local', ['super_admin'], ['ALL']);
        $c = $this->client()->app->c;
        $seeder = new DemoSeeder($this->db, $c);
        $r = $seeder->run('root@dm.local');

        $this->assertSame(12, $r['children']);
        $this->assertSame(12, (int) $this->db->value('SELECT COUNT(*) FROM children'));
        $this->assertSame(9, (int) $this->db->value("SELECT COUNT(*) FROM children WHERE status = 'INSCRIT'"));
        $this->assertSame(9, (int) $this->db->value("SELECT COUNT(*) FROM enrollments WHERE status = 'ACTIVE'"));
        $this->assertGreaterThan(5, $r['sessions']);
        $this->assertSame($r['sessions'], (int) $this->db->value('SELECT COUNT(*) FROM therapy_sessions'));
        $this->assertSame(6, $r['invoices']);
        $this->assertSame(4, $r['payments']);
        $this->assertCount(12, $r['accounts']);
        // comptabilité équilibrée : débit = crédit
        $this->assertSame((int) $this->db->value('SELECT SUM(debit) FROM journal_entry_lines'), (int) $this->db->value('SELECT SUM(credit) FROM journal_entry_lines'));
        // données fictives uniquement : adresses de test, mots de passe temporaires tous différents
        $this->assertSame(12, (int) $this->db->value("SELECT COUNT(*) FROM users WHERE must_change_password = 1 AND email LIKE '%.demo@example.test'"));
        // trois comptes Espace Parents fictifs, reliés à leur responsable, avec le rôle parent
        $this->assertSame(3, (int) $this->db->value("SELECT COUNT(*) FROM users u JOIN guardians g ON g.user_id = u.id JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE u.user_type = 'GUARDIAN' AND r.code = 'parent' AND u.email LIKE 'parent%.demo@example.test'"));
        $this->assertSame([], $seeder->parents((int) $this->db->value("SELECT id FROM users WHERE email = 'root@dm.local'")) === [] ? [] : ['doublon']);
        $this->assertCount(12, array_unique(array_column($r['accounts'], 1)));

        // jamais dans une application qui contient déjà des enfants
        $this->expectException(\RuntimeException::class);
        $seeder->run('root@dm.local');
    }
}
