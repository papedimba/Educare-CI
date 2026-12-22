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

    public function testModulesAreLoadedOnTopOfTheBaseDemo(): void
    {
        $this->makeAntenne('DM_B');
        $this->makeUser('root@dm.local', ['super_admin'], ['ALL']);
        $c = $this->client()->app->c;
        (new DemoSeeder($this->db, $c))->run('root@dm.local');
        try {
            $r = (new \App\Services\Ops\DemoSeederModules($this->db, $c))->run('root@dm.local');
        } catch (\App\Exceptions\ValidationException $e) {
            $this->fail('Validation : ' . json_encode($e->errors, JSON_UNESCAPED_UNICODE) . ' @ ' . $e->getTraceAsString());
        }
        // comptabilité équilibrée après paie, dépenses et encaissements
        $this->assertSame((int) $this->db->value('SELECT SUM(debit) FROM journal_entry_lines'), (int) $this->db->value('SELECT SUM(credit) FROM journal_entry_lines'));
        // les écrans des modules s'ouvrent avec les données d'exemple (droit complet), et l'Espace Parents aussi
        $rootUser = $this->db->one("SELECT * FROM users WHERE email = 'root@dm.local'");
        $this->db->update('users', ['mfa_enabled' => 1, 'mfa_secret' => 'x'], ['id' => $rootUser['id']]);
        $cl = $this->client()->loginAs($rootUser);
        foreach (['/children', '/direction', '/leisure', '/support', '/coaching', '/interventions', '/aesh', '/boarding'] as $url) {
            $this->assertSame(200, $cl->get($url)->status, $url);
        }
        $parent = $this->db->one("SELECT * FROM users WHERE email = 'parent1.demo@example.test'");
        $this->assertSame(302, $this->client()->loginAs($parent)->get('/portal')->status, 'changement de mot de passe exigé à la première connexion');
        $this->db->update('users', ['must_change_password' => 0], ['id' => $parent['id']]);
        $this->assertSame(200, $this->client()->loginAs($parent)->get('/portal')->status);
        // chaque lien du menu doit s'ouvrir pour la personne qui le voit (jamais de lien vers un refus)
        $opened = [];
        foreach ($this->db->all("SELECT * FROM users WHERE user_type <> 'GUARDIAN'") as $u) {
            $this->db->update('users', ['must_change_password' => 0], ['id' => $u['id']]);
            $web = $this->client()->loginAs($u);
            preg_match_all('/class="side-link[^"]*" href="([^"]+)"/', $web->get('/')->body, $m);
            foreach (array_unique($m[1]) as $href) {
                $this->assertSame(200, $web->get($href)->status, $u['email'] . ' ' . $href);
                $opened[$href] = true;
            }
        }
        foreach (['/finance/catalog', '/finance/payers', '/finance/boarding', '/finance/suppliers', '/finance/accounts', '/finance/transfers', '/finance/accounting/ledger', '/finance/accounting/trial-balance', '/finance/accounting/periods', '/hr/payroll'] as $href) {
            $this->assertArrayHasKey($href, $opened, $href);
        }

        // bulletin publié : le parent voit les notes par matière et la moyenne de SON enfant
        $pub = $this->db->one('SELECT c.uuid, g.user_id FROM report_cards rc JOIN children c ON c.id = rc.child_id JOIN child_guardians cg ON cg.child_id = c.id JOIN guardians g ON g.id = cg.guardian_id JOIN users u ON u.id = g.user_id WHERE rc.published_at IS NOT NULL LIMIT 1');
        $this->assertNotNull($pub);
        $this->db->update('users', ['must_change_password' => 0], ['id' => $pub['user_id']]);
        $body = $this->client()->loginAs($this->db->one('SELECT * FROM users WHERE id = ?', [$pub['user_id']]))->get('/portal/children/' . $pub['uuid'] . '/reportcards')->body;
        $this->assertStringContainsString('Mathématiques', $body);
        $this->assertStringContainsString('Moyenne :', $body);
        $line = static fn (?int $s, int $m = 2000): array => ['score_x100' => $s, 'max_x100' => $m];
        $this->assertSame(1333, \App\Services\SchoolService::average([$line(1200), $line(1400), $line(1400), $line(null)]));
        $this->assertSame(1500, \App\Services\SchoolService::average([$line(750, 1000)]));
        $this->assertNull(\App\Services\SchoolService::average([$line(null)]));
        $this->assertGreaterThan(0, $r['notes']);
        $this->assertGreaterThan(0, $r['écrits cliniques']);
        $this->expectException(\RuntimeException::class);
        (new \App\Services\Ops\DemoSeederModules($this->db, $c))->run('root@dm.local');
    }
}
