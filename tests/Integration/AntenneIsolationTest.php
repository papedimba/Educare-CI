<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\TestCase;

/** Isolation entre antennes et anti-escalade de privilèges (exigence 13 : tests d'isolation). */
final class AntenneIsolationTest extends TestCase
{
    private array $a;
    private array $b;
    private array $dirA;     // directeur de l'antenne A
    private array $userA;    // secrétaire en A
    private array $userB;    // secrétaire en B
    private array $dg;       // directeur général (toutes antennes)

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('ISO_A');
        $this->b = $this->makeAntenne('ISO_B');
        $this->dirA = $this->makeUser('dir.a@test.local', ['directeur_antenne'], ['ISO_A'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $this->userA = $this->makeUser('sec.a@test.local', ['secretaire'], ['ISO_A']);
        $this->userB = $this->makeUser('sec.b@test.local', ['secretaire'], ['ISO_B']);
        $this->dg = $this->makeUser('dg@test.local', ['directeur_general'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
    }

    public function testUserListIsScopedToActorAntennes(): void
    {
        $r = $this->client()->loginAs($this->dirA)->get('/admin/users');
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('sec.a@test.local', $r->body);
        $this->assertStringNotContainsString('sec.b@test.local', $r->body);
        $this->assertStringNotContainsString('dg@test.local', $r->body, 'compte à périmètre global invisible');
    }

    public function testGlobalScopeSeesEveryone(): void
    {
        $body = $this->client()->loginAs($this->dg)->get('/admin/users')->body;
        foreach (['sec.a@test.local', 'sec.b@test.local', 'dir.a@test.local'] as $e) {
            $this->assertStringContainsString($e, $body);
        }
    }

    public function testIdorOnUserFromOtherAntenneIs404ForEveryVerb(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        $uuid = $this->userB['uuid'];
        $this->assertSame(404, $c->get("/admin/users/$uuid")->status);
        $this->assertSame(404, $c->post("/admin/users/$uuid", ['display_name' => 'Piraté', 'status' => 'DISABLED'])->status);
        $this->assertSame(404, $c->post("/admin/users/$uuid/reset-password")->status);
        $this->assertSame(404, $c->post("/admin/users/$uuid/reset-mfa")->status);
        $this->assertSame('Fictif sec.b@test.local', $this->db->value('SELECT display_name FROM users WHERE id = ?', [$this->userB['id']]));
        // un identifiant inexistant est indiscernable d'un identifiant hors périmètre
        $this->assertSame(404, $c->get('/admin/users/123e4567-e89b-42d3-a456-426614174000')->status);
    }

    public function testCannotCreateUserInForeignAntenneOrWithGlobalScope(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        foreach ([[$this->b['uuid']], ['ALL']] as $antennes) {
            $r = $c->post('/admin/users', [
                'email' => 'nouveau' . count($antennes) . '@test.local', 'display_name' => 'Nouveau',
                'roles' => [$this->roleUuid('secretaire')], 'antennes' => $antennes,
            ]);
            $this->assertSame(422, $r->status);
        }
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM users WHERE email LIKE 'nouveau%'"));
    }

    public function testCreateUserInOwnAntenneWorksAndHasMandatoryPasswordChange(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        $r = $c->post('/admin/users', [
            'email' => 'Nouveau.Ok@test.local', 'display_name' => 'Nouvel Agent',
            'roles' => [$this->roleUuid('secretaire')], 'antennes' => [$this->a['uuid']],
        ]);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('affiché une seule fois', $r->body);
        $u = $this->db->one("SELECT * FROM users WHERE email = 'nouveau.ok@test.local'");
        $this->assertNotNull($u);
        $this->assertSame(1, (int) $u['must_change_password']);
        $this->assertSame('STAFF', $u['user_type']);
        // le mot de passe temporaire affiché fonctionne, et n'est pas stocké en clair
        preg_match('#secret-box user-select-all">([^<]+)<#', $r->body, $m);
        $this->assertTrue($this->hasher->verify($m[1], $u['password_hash']));
        $this->assertStringNotContainsString($m[1], (string) $this->db->value('SELECT GROUP_CONCAT(COALESCE(after_json,"")) FROM audit_logs'));
    }

    public function testCannotAssignRoleWithPermissionsOneDoesNotHold(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        $r = $c->post('/admin/users', [
            'email' => 'esc.super@test.local', 'display_name' => 'Escalade',
            'roles' => [$this->roleUuid('super_admin')], 'antennes' => [$this->a['uuid']],
        ]);
        $this->assertSame(422, $r->status);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM users WHERE email LIKE 'esc.%'"));
    }

    /** Invariant : une attribution ne peut jamais dépasser les permissions de l'acteur NI son périmètre d'antennes. */
    public function testSubsetRoleAssignmentNeverWidensScope(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        // Le rôle DG porte des permissions que le directeur d'antenne n'a pas (données médicales) : il ne peut plus l'attribuer (anti-escalade).
        $this->assertSame(422, $c->post('/admin/users', ['email' => 'dg.local@test.local', 'display_name' => 'DG local',
            'roles' => [$this->roleUuid('directeur_general')], 'antennes' => [$this->a['uuid']]])->status);
        $this->assertNull($this->db->one("SELECT id FROM users WHERE email = 'dg.local@test.local'"));
        // Un rôle dont les permissions sont un sous-ensemble des siennes est attribuable, mais jamais avec un périmètre global.
        $c->post('/admin/users', ['email' => 'sec.local@test.local', 'display_name' => 'Secrétaire locale',
            'roles' => [$this->roleUuid('secretaire')], 'antennes' => [$this->a['uuid']]]);
        $this->assertSame(422, $c->post('/admin/users', ['email' => 'sec.global@test.local', 'display_name' => 'Secrétaire globale',
            'roles' => [$this->roleUuid('secretaire')], 'antennes' => ['ALL']])->status);
        $u = $this->db->one("SELECT id FROM users WHERE email = 'sec.local@test.local'");
        $this->assertNotNull($u);
        $this->assertFalse($this->client()->app->c->get(\App\Services\AccessControl::class)->scopeFor((int) $u['id'])->isAll());
    }

    public function testCannotManageMorePrivilegedUserInSameAntenne(): void
    {
        $boss = $this->makeUser('boss.a@test.local', ['super_admin'], ['ISO_A'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $c = $this->client()->loginAs($this->dirA);
        $this->assertSame(403, $c->get('/admin/users/' . $boss['uuid'])->status);
        $this->assertSame(403, $c->post('/admin/users/' . $boss['uuid'] . '/reset-password')->status);
        $this->assertSame(403, $c->post('/admin/users/' . $boss['uuid'], ['display_name' => 'X', 'status' => 'DISABLED'])->status);
    }

    public function testCannotChangeOwnRolesOrDisableSelf(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        $before = $this->db->value('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND valid_to IS NULL', [$this->dirA['id']]);
        $r = $c->post('/admin/users/' . $this->dirA['uuid'], [
            'display_name' => 'Moi', 'status' => 'ACTIVE', 'roles' => [$this->roleUuid('directeur_general')], 'antennes' => ['ALL', $this->b['uuid']],
        ]);
        $this->assertSame(302, $r->status);
        $this->assertSame($before, $this->db->value('SELECT COUNT(*) FROM user_roles WHERE user_id = ? AND valid_to IS NULL', [$this->dirA['id']]));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM user_antennes WHERE user_id = ? AND valid_to IS NULL', [$this->dirA['id']]));
        $r = $c->post('/admin/users/' . $this->dirA['uuid'], ['display_name' => 'Moi', 'status' => 'DISABLED']);
        $this->assertSame(422, $r->status);
    }

    public function testEditKeepsAntennesOutsideActorScope(): void
    {
        // userAB a accès à A et B ; le directeur de A ne voit que A mais ne doit pas retirer B en éditant
        $ab = $this->makeUser('ab@test.local', ['secretaire'], ['ISO_A', 'ISO_B']);
        $c = $this->client()->loginAs($this->dirA);
        $r = $c->post('/admin/users/' . $ab['uuid'], [
            'display_name' => 'Agent AB', 'status' => 'ACTIVE', 'roles' => [$this->roleUuid('secretaire')], 'antennes' => [$this->a['uuid']],
        ]);
        $this->assertSame(302, $r->status);
        $active = array_map('intval', array_column($this->db->all('SELECT antenne_id FROM user_antennes WHERE user_id = ? AND valid_to IS NULL', [$ab['id']]), 'antenne_id'));
        sort($active);
        $this->assertSame([(int) $this->a['id'], (int) $this->b['id']], $active);
    }

    public function testRoleChangesAreHistorizedNotOverwritten(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        $c->post('/admin/users/' . $this->userA['uuid'], [
            'display_name' => 'Agent A', 'status' => 'ACTIVE', 'roles' => [$this->roleUuid('administrateur')], 'antennes' => [$this->a['uuid']],
        ]);
        $rows = $this->db->all('SELECT valid_to FROM user_roles WHERE user_id = ?', [$this->userA['id']]);
        $this->assertCount(2, $rows, 'ancien rôle clôturé, nouveau rôle ajouté');
        $this->assertCount(1, array_filter($rows, static fn ($r) => $r['valid_to'] === null));
    }

    public function testAntenneListAndEditAreScoped(): void
    {
        $c = $this->client()->loginAs($this->dirA);
        $body = $c->get('/admin/antennes')->body;
        $this->assertStringContainsString('ISO_A', $body);
        $this->assertStringNotContainsString('ISO_B', $body);
        $this->assertSame(404, $c->get('/admin/antennes/' . $this->b['uuid'])->status);
        $this->assertSame(404, $c->post('/admin/antennes/' . $this->b['uuid'], ['name' => 'Piraté'])->status);
        $this->assertSame(200, $c->get('/admin/antennes/' . $this->a['uuid'])->status);
        // création d'antenne réservée à la direction centrale (périmètre global)
        $this->assertSame(403, $c->post('/admin/antennes', ['code' => 'NOUV', 'name' => 'Nouvelle'])->status);
    }

    public function testGlobalDirectorCreatesAntenneAndDuplicateCodeIsRejected(): void
    {
        $su = $this->makeUser('su@test.local', ['super_admin'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $c = $this->client()->loginAs($su);
        $this->assertSame(302, $c->post('/admin/antennes', ['code' => 'NEW_C', 'name' => 'Antenne C'])->status);
        $this->assertSame(422, $c->post('/admin/antennes', ['code' => 'NEW_C', 'name' => 'Doublon'])->status);
        $this->assertSame(422, $c->post('/admin/antennes', ['code' => 'bad code!', 'name' => 'X'])->status);
    }

    public function testReferenceDataIsScopedAndWriteChecksAntenne(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('rooms', ['uuid' => '11111111-1111-4111-8111-111111111111', 'antenne_id' => $this->a['id'], 'name' => 'Salle Alpha', 'created_at' => $now, 'updated_at' => $now]);
        $this->db->insert('rooms', ['uuid' => '22222222-2222-4222-8222-222222222222', 'antenne_id' => $this->b['id'], 'name' => 'Salle Beta', 'created_at' => $now, 'updated_at' => $now]);
        $c = $this->client()->loginAs($this->dirA);
        $body = $c->get('/admin/ref/rooms')->body;
        $this->assertStringContainsString('Salle Alpha', $body);
        $this->assertStringNotContainsString('Salle Beta', $body);
        $this->assertSame(404, $c->get('/admin/ref/rooms/22222222-2222-4222-8222-222222222222')->status);
        $this->assertSame(404, $c->post('/admin/ref/rooms/22222222-2222-4222-8222-222222222222', ['antenne_id' => $this->a['id'], 'name' => 'Vol'])->status);
        // création dans une antenne étrangère refusée
        $this->assertSame(422, $c->post('/admin/ref/rooms', ['antenne_id' => $this->b['id'], 'name' => 'Intrus'])->status);
        // création valide dans son antenne
        $this->assertSame(302, $c->post('/admin/ref/rooms', ['antenne_id' => $this->a['id'], 'name' => 'Salle Gamma', 'capacity' => '12'])->status);
        // déplacement d'une salle vers une antenne étrangère refusé
        $this->assertSame(422, $c->post('/admin/ref/rooms/11111111-1111-4111-8111-111111111111', ['antenne_id' => $this->b['id'], 'name' => 'Salle Alpha'])->status);
        // entité inconnue
        $this->assertSame(404, $c->get('/admin/ref/users')->status);
    }

    public function testSchoolYearsAreCentralOnly(): void
    {
        $data = ['label' => '2031-2032', 'start_date' => '2031-09-01', 'end_date' => '2032-06-30', 'is_current' => '1'];
        $this->assertSame(403, $this->client()->loginAs($this->dirA)->post('/admin/ref/school-years', $data)->status);
        $su = $this->makeUser('su2@test.local', ['super_admin'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $c = $this->client()->loginAs($su);
        $this->assertSame(422, $c->post('/admin/ref/school-years', ['end_date' => '2031-01-01'] + $data)->status, 'fin avant début');
        $this->assertSame(302, $c->post('/admin/ref/school-years', $data)->status);
        $this->assertSame(302, $c->post('/admin/ref/school-years', ['label' => '2032-2033', 'start_date' => '2032-09-01', 'end_date' => '2033-06-30', 'is_current' => '1'])->status);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM school_years WHERE is_current = 1'), 'une seule année en cours');
    }

    public function testAuditViewerSeesOnlyOwnScope(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('audit_logs', ['action' => 'test.in_a', 'antenne_id' => $this->a['id'], 'created_at' => $now]);
        $this->db->insert('audit_logs', ['action' => 'test.in_b', 'antenne_id' => $this->b['id'], 'created_at' => $now]);
        $this->db->insert('audit_logs', ['action' => 'test.no_antenne', 'antenne_id' => null, 'created_at' => $now]);
        $body = $this->client()->loginAs($this->dirA)->get('/admin/audit', ['action' => 'test.'])->body;
        $this->assertStringContainsString('test.in_a', $body);
        $this->assertStringNotContainsString('test.in_b', $body);
        $this->assertStringNotContainsString('test.no_antenne', $body);
        $all = $this->client()->loginAs($this->dg)->get('/admin/audit', ['action' => 'test.'])->body;
        $this->assertStringContainsString('test.in_b', $all);
        $this->assertStringContainsString('test.no_antenne', $all);
    }
}
