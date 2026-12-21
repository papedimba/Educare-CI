<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\GuardianService;
use App\Services\Support\SupportService;
use Tests\TestCase;

/** Phase 7c : soutien scolaire. Données fictives. */
final class SupportTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $dirA;
    private array $dirB;
    private array $teacher;
    private array $other;
    private array $compta;
    private array $child;
    private array $child2;
    private array $parent;
    private array $parent2;
    private int $link;
    private string $year;
    private SupportService $svc;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('SP_A');
        $this->b = $this->makeAntenne('SP_B');
        $this->dirA = $this->makeUser('dir.a@sp.local', ['directeur_antenne'], ['SP_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@sp.local', ['directeur_antenne'], ['SP_B'], self::MFA);
        $this->teacher = $this->makeUser('ens@sp.local', ['enseignant'], ['SP_A'], self::MFA);
        $this->other = $this->makeUser('ens2@sp.local', ['enseignant'], ['SP_A'], self::MFA);
        $this->compta = $this->makeUser('compta@sp.local', ['comptable'], ['SP_A'], self::MFA);
        $this->child = $this->child('SP-1', $this->a);
        $this->child2 = $this->child('SP-2', $this->a);
        [$this->parent, $this->link] = $this->parent('p1@sp.local', $this->child);
        [$this->parent2] = $this->parent('p2@sp.local', $this->child2);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('school_years', ['uuid' => Uuid::v4(), 'label' => 'SP-' . gmdate('YmdHis'), 'start_date' => gmdate('Y-m-d', strtotime('-60 days')), 'end_date' => gmdate('Y-m-d', strtotime('+200 days')), 'is_current' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $this->year = (string) $this->db->value('SELECT uuid FROM school_years ORDER BY id DESC LIMIT 1');
        $this->svc = $this->client()->app->c->get(SupportService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
    }

    private function child(string $mat, array $ant): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => $mat, 'last_name' => 'FICTIF', 'first_name' => $mat, 'birth_date' => '2015-05-05', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $ant['id'], 'created_at' => $now, 'updated_at' => $now]);
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    /** @return array{0:array<string,mixed>,1:int} */
    private function parent(string $email, array $child): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => substr($email, 0, 2), 'phone' => '+22500000000', 'email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => 1, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions(true, false) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $u = $this->makeUser($email, ['parent'], [], ['user_type' => 'GUARDIAN']);
        $this->db->update('guardians', ['user_id' => $u['id']], ['id' => $gid]);
        return [$u, $link];
    }

    private function actor(array $u): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], $ac->permissionsFor((int) $u['id']), $ac->scopeFor((int) $u['id']));
    }

    private function fails(callable $fn, string $class = ValidationException::class): void
    {
        try {
            $fn();
            $this->fail('exception attendue');
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $e->getMessage());
        }
    }

    private function group(int $cap = 5, string $name = ''): string
    {
        return $this->svc->createGroup($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'school_year' => $this->year, 'name' => $name ?: 'Atelier ' . Uuid::v4(), 'subject' => 'Lecture', 'capacity' => (string) $cap], $this->req);
    }

    private function staffed(): string
    {
        $g = $this->group();
        $this->svc->assignStaff($this->actor($this->dirA), $g, $this->teacher['uuid'], $this->req);
        $this->svc->addMember($this->actor($this->dirA), $g, $this->child['uuid'], $this->req);
        return $g;
    }

    public function testVisibilityIsLimitedToOwnWorkshops(): void
    {
        $g = $this->staffed();
        $g2 = $this->group();
        $this->assertCount(1, $this->svc->groups($this->actor($this->teacher)));
        $this->assertCount(2, $this->svc->groups($this->actor($this->dirA)));
        $this->assertCount(0, $this->svc->groups($this->actor($this->other)));
        $this->assertSame(200, $this->client()->loginAs($this->teacher)->get("/support/groups/$g")->status);
        $gbody = $this->client()->loginAs($this->teacher)->get("/support/groups/$g")->body;
        $this->assertStringContainsString('Document confidentiel', $gbody);
        $this->assertSame(404, $this->client()->loginAs($this->teacher)->get("/support/groups/$g2")->status, 'atelier non intervenant');
        $this->assertSame(404, $this->client()->loginAs($this->other)->get("/support/groups/$g")->status);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/support/groups/$g")->status, 'autre antenne');
        $this->assertSame(403, $this->client()->loginAs($this->compta)->get('/support')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->post('/support/groups', [])->status, 'création réservée à support.manage');
        $this->fails(fn () => $this->svc->createGroup($this->actor($this->dirB), ['antenne' => $this->a['uuid'], 'school_year' => $this->year, 'name' => 'X', 'subject' => 'Y', 'capacity' => '3'], $this->req));
        $this->fails(fn () => $this->svc->createGroup($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'school_year' => $this->year, 'name' => 'Dup', 'subject' => 'Y', 'capacity' => '0'], $this->req));
    }

    public function testStaffAndMembersRules(): void
    {
        $g = $this->group(1, 'Petit');
        $d = $this->actor($this->dirA);
        $this->fails(fn () => $this->svc->assignStaff($d, $g, $this->compta['uuid'], $this->req));  // sans support.teach
        $this->fails(fn () => $this->svc->assignStaff($d, $g, $this->makeUser('ens.b@sp.local', ['enseignant'], ['SP_B'], self::MFA)['uuid'], $this->req)); // autre antenne
        $this->fails(fn () => $this->svc->addMember($d, $g, $this->child('SP-B', $this->b)['uuid'], $this->req)); // enfant d'une autre antenne
        $this->svc->addMember($d, $g, $this->child['uuid'], $this->req);
        $this->fails(fn () => $this->svc->addMember($d, $g, $this->child['uuid'], $this->req));  // doublon
        $this->fails(fn () => $this->svc->addMember($d, $g, $this->child2['uuid'], $this->req)); // capacité
        $this->fails(fn () => $this->svc->addMember($this->actor($this->teacher), $g, $this->child2['uuid'], $this->req), HttpException::class);
        // un enfant peut suivre plusieurs ateliers
        $g2 = $this->group();
        $this->svc->addMember($d, $g2, $this->child['uuid'], $this->req);
        $this->assertSame(2, (int) $this->db->value("SELECT COUNT(*) FROM support_members WHERE child_id = ? AND status = 'ACTIF'", [$this->child['id']]));
        $m = (string) $this->db->value('SELECT uuid FROM support_members WHERE group_id = (SELECT id FROM support_groups WHERE uuid = ?)', [$g]);
        $this->svc->endMember($d, $m, $this->req);
        $this->svc->addMember($d, $g, $this->child2['uuid'], $this->req); // place libérée
        $this->svc->closeGroup($d, $g, $this->req);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM support_members m JOIN support_groups x ON x.id = m.group_id WHERE x.uuid = ? AND m.status = 'ACTIF'", [$g]));
        $this->fails(fn () => $this->svc->addMember($d, $g, $this->child['uuid'], $this->req));
    }

    public function testSessionsAndAttendance(): void
    {
        $g = $this->staffed();
        $t = $this->actor($this->teacher);
        $day = gmdate('Y-m-d');
        $s = $this->svc->addSession($t, $g, ['session_date' => $day, 'start_time' => '15:00', 'end_time' => '16:00', 'topic' => 'Lecture'], $this->req);
        $this->fails(fn () => $this->svc->addSession($t, $g, ['session_date' => $day, 'start_time' => '15:30', 'end_time' => '16:30'], $this->req)); // chevauchement
        $this->fails(fn () => $this->svc->addSession($this->actor($this->other), $g, ['session_date' => $day, 'start_time' => '17:00', 'end_time' => '18:00'], $this->req), HttpException::class);
        $future = $this->svc->addSession($t, $g, ['session_date' => gmdate('Y-m-d', strtotime('+2 days')), 'start_time' => '15:00', 'end_time' => '16:00'], $this->req);
        $this->fails(fn () => $this->svc->record($t, $future, [$this->child['uuid'] => 'PRESENT'], $this->req));
        $this->fails(fn () => $this->svc->record($t, $s, [$this->child2['uuid'] => 'PRESENT'], $this->req)); // non membre
        $this->fails(fn () => $this->svc->record($t, $s, [$this->child['uuid'] => 'BOF'], $this->req));
        $this->fails(fn () => $this->svc->record($this->actor($this->other), $s, [$this->child['uuid'] => 'PRESENT'], $this->req), HttpException::class);
        $this->assertSame(1, $this->svc->record($t, $s, [$this->child['uuid'] => 'RETARD'], $this->req));
        $this->svc->record($t, $s, [$this->child['uuid'] => 'PRESENT'], $this->req);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM support_attendance'));
        $this->fails(fn () => $this->svc->cancelSession($t, $s, $this->req));
        $this->svc->cancelSession($t, $future, $this->req);
        $this->assertSame(200, $this->client()->loginAs($this->teacher)->get("/support/sessions/$s")->status);
        $sb = $this->client()->loginAs($this->teacher)->get("/support/sessions/$s")->body;
        foreach (['print-head', 'print-signatures', 'data-print'] as $n) {
            $this->assertStringContainsString($n, $sb, $n);
        }
        $this->assertSame(404, $this->client()->loginAs($this->other)->get("/support/sessions/$s")->status);
    }

    public function testObjectivesAreEncryptedAndSharedToParentsOnlyOnExplicitAct(): void
    {
        $g = $this->staffed();
        $t = $this->actor($this->teacher);
        $this->svc->addObjective($t, $g, $this->child['uuid'], 'OBJECTIF-SECRET-FICTIF lire 10 mots', $this->req);
        $this->fails(fn () => $this->svc->addObjective($t, $g, $this->child2['uuid'], 'Autre enfant', $this->req)); // hors atelier
        $this->fails(fn () => $this->svc->addObjective($t, $g, $this->child['uuid'], 'x', $this->req));
        $this->assertStringNotContainsString('SECRET', (string) $this->db->value('SELECT text_enc FROM support_objectives'));
        $o = (string) $this->db->value('SELECT uuid FROM support_objectives');
        $portal = fn () => $this->client()->loginAs($this->parent)->get('/portal/children/' . $this->child['uuid'] . '/support');
        $this->assertSame(200, $portal()->status);
        $this->assertStringContainsString('Lecture', $portal()->body, 'atelier visible');
        $this->assertStringNotContainsString('OBJECTIF-SECRET', $portal()->body, 'jamais visible par défaut');
        $this->svc->setObjectiveStatus($t, $o, 'EN_COURS', $this->req);
        $this->fails(fn () => $this->svc->shareObjective($t, $o, true, 'Bilan', $this->req), HttpException::class); // l'enseignant ne partage pas
        $d = $this->actor($this->dirA);
        $this->fails(fn () => $this->svc->shareObjective($d, $o, true, '', $this->req));
        $this->svc->shareObjective($d, $o, true, 'Présenté aux parents', $this->req);
        $this->assertStringContainsString('OBJECTIF-SECRET', $portal()->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Soutien scolaire'", [$this->parent['id']]));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE body LIKE '%OBJECTIF-SECRET%'"), 'notification générique');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ?", [$this->parent2['id']]));
        $this->assertStringNotContainsString('OBJECTIF-SECRET', $this->client()->loginAs($this->parent2)->get('/portal/children/' . $this->child['uuid'] . '/support')->body, 'autre famille');
        $this->assertContains($this->client()->loginAs($this->parent2)->get('/portal/children/' . $this->child['uuid'] . '/support')->status, [403, 404]);
        try {
            $this->db->execute('UPDATE support_objectives SET parent_visible = 1, share_reason = NULL WHERE uuid = ?', [$o]);
            $this->fail('CHECK SQL attendu');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
        $this->svc->shareObjective($d, $o, false, 'Retrait demandé', $this->req);
        $this->assertStringNotContainsString('OBJECTIF-SECRET', $portal()->body);
        // droit parent retiré
        $this->db->execute("UPDATE guardian_permissions SET granted = 0 WHERE child_guardian_id = ? AND permission_code = 'portal.support.view'", [$this->link]);
        $this->assertContains($portal()->status, [403, 404]);
    }
}
