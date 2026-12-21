<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\Coaching\CoachingService;
use App\Services\Coaching\CoachingWorkshopService;
use App\Services\GuardianService;
use Tests\TestCase;

/** Phase 7f : coaching parental. Données fictives. */
final class CoachingTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $dirA;
    private array $dirB;
    private array $coach;
    private array $coach2;
    private array $compta;
    private array $child;
    private array $child2;
    private array $parent;
    private array $parent2;
    private int $link;
    private CoachingService $svc;
    private CoachingWorkshopService $ws;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('CC_A');
        $this->b = $this->makeAntenne('CC_B');
        $this->dirA = $this->makeUser('dir.a@cc.local', ['directeur_antenne'], ['CC_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@cc.local', ['directeur_antenne'], ['CC_B'], self::MFA);
        $this->coach = $this->makeUser('coach@cc.local', ['psychologue'], ['CC_A'], self::MFA);
        $this->coach2 = $this->makeUser('coach2@cc.local', ['educateur_specialise'], ['CC_A'], self::MFA);
        $this->compta = $this->makeUser('compta@cc.local', ['comptable'], ['CC_A'], self::MFA);
        $this->child = $this->child('CC-1', $this->a);
        $this->child2 = $this->child('CC-2', $this->a);
        [$this->parent, $this->link] = $this->parent('p1@cc.local', $this->child);
        [$this->parent2] = $this->parent('p2@cc.local', $this->child2);
        $this->svc = $this->client()->app->c->get(CoachingService::class);
        $this->ws = $this->client()->app->c->get(CoachingWorkshopService::class);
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

    private function open(?array $child = null, ?array $coach = null): string
    {
        return $this->svc->open($this->actor($this->dirA), ($child ?? $this->child)['uuid'], ($coach ?? $this->coach)['uuid'], 'Aider la famille à gérer les crises', $this->req);
    }

    private function workshop(string $date = null, int $cap = 5, ?array $trainer = null): string
    {
        return $this->ws->create($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'title' => 'Comprendre les routines', 'workshop_date' => $date ?? gmdate('Y-m-d', strtotime('+7 days')), 'start_time' => '09:00', 'end_time' => '11:00', 'capacity' => $cap, 'trainer' => ($trainer ?? $this->coach)['uuid']], $this->req);
    }

    private function guardian(array $child): string
    {
        return (string) $this->db->value('SELECT g.uuid FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id WHERE cg.child_id = ?', [$child['id']]);
    }

    public function testOpenRulesAndScope(): void
    {
        $uuid = $this->open();
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM coaching_cases WHERE uuid = ?', [$uuid]));
        $this->assertStringNotContainsString('crises', (string) $this->db->value('SELECT goal_enc FROM coaching_cases WHERE uuid = ?', [$uuid]), 'objectif chiffré');
        $this->fails(fn () => $this->open(), ValidationException::class); // un seul accompagnement ouvert
        $this->fails(fn () => $this->svc->open($this->actor($this->dirB), $this->child2['uuid'], $this->coach['uuid'], 'Objectif', $this->req)); // hors périmètre
        $this->fails(fn () => $this->svc->open($this->actor($this->dirA), $this->child2['uuid'], $this->dirA['uuid'], 'Objectif', $this->req)); // coach sans coaching.coach
        $this->fails(fn () => $this->svc->open($this->actor($this->coach), $this->child2['uuid'], $this->coach['uuid'], 'Objectif', $this->req), HttpException::class); // pas de coaching.manage
        $this->fails(fn () => $this->svc->open($this->actor($this->dirA), $this->child2['uuid'], $this->coach['uuid'], 'ab', $this->req));
        $this->svc->close($this->actor($this->dirA), $uuid, $this->req);
        $this->assertNotSame('', $this->open()); // rouvrable après clôture
    }

    public function testCaseVisibilityPerCoach(): void
    {
        $uuid = $this->open();
        $this->assertSame($uuid, $this->svc->case($this->actor($this->coach), $uuid)['uuid']);
        $this->assertSame($uuid, $this->svc->case($this->actor($this->dirA), $uuid)['uuid']);
        $this->fails(fn () => $this->svc->case($this->actor($this->coach2), $uuid), HttpException::class);
        $this->fails(fn () => $this->svc->case($this->actor($this->dirB), $uuid), HttpException::class);
        $this->fails(fn () => $this->svc->case($this->actor($this->compta), $uuid), HttpException::class);
        $this->assertCount(0, $this->svc->cases($this->actor($this->coach2)));
        $this->assertCount(1, $this->svc->cases($this->actor($this->coach)));
        $this->assertCount(0, $this->svc->cases($this->actor($this->dirB)));
        $this->svc->case($this->actor($this->coach), $uuid, true, $this->req);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource = 'coaching.case' AND user_id = ?", [$this->coach['id']]));
    }

    public function testNotesRules(): void
    {
        $uuid = $this->open();
        $today = gmdate('Y-m-d');
        $this->svc->addNote($this->actor($this->coach), $uuid, $today, 'ENTRETIEN', 'NOTE-SECRETE entretien avec la mère', $this->req);
        $this->assertStringNotContainsString('NOTE-SECRETE', (string) $this->db->value('SELECT content_enc FROM coaching_notes LIMIT 1'), 'chiffré');
        $this->assertSame('NOTE-SECRETE entretien avec la mère', $this->svc->notes($this->svc->case($this->actor($this->coach), $uuid))[0]['content']);
        $this->fails(fn () => $this->svc->addNote($this->actor($this->dirA), $uuid, $today, 'APPEL', 'Gestionnaire non coach', $this->req), HttpException::class);
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach2), $uuid, $today, 'APPEL', 'Autre coach', $this->req), HttpException::class);
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach), $uuid, gmdate('Y-m-d', strtotime('+1 day')), 'APPEL', 'Futur', $this->req));
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach), $uuid, gmdate('Y-m-d', strtotime('-1 day')), 'APPEL', 'Avant ouverture', $this->req));
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach), $uuid, $today, 'XXX', 'Type inconnu', $this->req));
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach), $uuid, $today, 'APPEL', 'a', $this->req));
        $this->svc->reassign($this->actor($this->dirA), $uuid, $this->coach2['uuid'], $this->req);
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach), $uuid, $today, 'APPEL', 'Ancien coach', $this->req), HttpException::class);
        $this->svc->addNote($this->actor($this->coach2), $uuid, $today, 'VISITE', 'Nouveau coach', $this->req);
        $this->svc->close($this->actor($this->coach2), $uuid, $this->req);
        $this->fails(fn () => $this->svc->addNote($this->actor($this->coach2), $uuid, $today, 'APPEL', 'Dossier clos', $this->req));
        $this->fails(fn () => $this->svc->reassign($this->actor($this->dirA), $uuid, $this->coach['uuid'], $this->req));
    }

    public function testShareNoteToParentsMotivatedAndIsolated(): void
    {
        $uuid = $this->open();
        $this->svc->addNote($this->actor($this->coach), $uuid, gmdate('Y-m-d'), 'ENTRETIEN', 'COMPTE-RENDU-FAMILLE', $this->req);
        $note = (string) $this->db->value('SELECT uuid FROM coaching_notes LIMIT 1');
        $portal = fn (array $u, array $child) => $this->client()->loginAs($u)->get('/portal/children/' . $child['uuid'] . '/coaching');
        $this->assertSame(200, $portal($this->parent, $this->child)->status);
        $this->assertStringNotContainsString('COMPTE-RENDU-FAMILLE', $portal($this->parent, $this->child)->body, 'jamais visible par défaut');
        $this->fails(fn () => $this->svc->shareNote($this->actor($this->coach), $note, true, 'Information utile', $this->req), HttpException::class); // pas coaching.share
        $dir = $this->actor($this->dirA);
        $this->fails(fn () => $this->svc->shareNote($dir, $note, true, 'abc', $this->req)); // motif obligatoire
        $this->fails(fn () => $this->svc->shareNote($this->actor($this->dirB), $note, true, 'Motif valable', $this->req), HttpException::class);
        $this->assertSame(0, (int) $this->db->value('SELECT parent_visible FROM coaching_notes WHERE uuid = ?', [$note]));
        $this->svc->shareNote($dir, $note, true, 'Restitution convenue avec la famille', $this->req);
        $this->assertStringContainsString('COMPTE-RENDU-FAMILLE', $portal($this->parent, $this->child)->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->parent['id']]));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->parent2['id']]));
        $this->assertStringNotContainsString('COMPTE-RENDU-FAMILLE', $portal($this->parent2, $this->child2)->body, 'autre famille');
        $this->assertContains($portal($this->parent2, $this->child)->status, [403, 404]);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'coaching.note_shared'"));
        $this->db->execute("UPDATE child_guardians SET has_parental_authority = 1 WHERE id = ?", [$this->link]);
        $this->db->execute("UPDATE guardian_permissions SET granted = 0 WHERE child_guardian_id = ? AND permission_code = 'portal.coaching.view'", [$this->link]);
        $this->assertStringNotContainsString('COMPTE-RENDU-FAMILLE', $portal($this->parent, $this->child)->body, 'droit retiré');
        $this->db->execute("UPDATE guardian_permissions SET granted = 1 WHERE child_guardian_id = ? AND permission_code = 'portal.coaching.view'", [$this->link]);
        $this->svc->shareNote($dir, $note, false, 'Retrait à la demande', $this->req);
        $this->assertStringNotContainsString('COMPTE-RENDU-FAMILLE', $portal($this->parent, $this->child)->body, 'partage retiré');
        $this->expectException(\PDOException::class); // CHECK SQL : partage sans motif impossible
        $this->db->execute('UPDATE coaching_notes SET parent_visible = 1 WHERE uuid = ?', [$note]);
    }

    public function testWorkshopRules(): void
    {
        $dir = $this->actor($this->dirA);
        $w = $this->workshop();
        $this->fails(fn () => $this->ws->create($dir, ['antenne' => $this->b['uuid'], 'title' => 'Hors périmètre', 'workshop_date' => gmdate('Y-m-d', strtotime('+3 days')), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 3], $this->req));
        $this->fails(fn () => $this->ws->create($dir, ['antenne' => $this->a['uuid'], 'title' => 'Passée', 'workshop_date' => gmdate('Y-m-d', strtotime('-1 day')), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 3], $this->req));
        $this->fails(fn () => $this->ws->create($dir, ['antenne' => $this->a['uuid'], 'title' => 'Horaires', 'workshop_date' => gmdate('Y-m-d', strtotime('+3 days')), 'start_time' => '10:00', 'end_time' => '09:00', 'capacity' => 3], $this->req));
        $this->fails(fn () => $this->ws->create($this->actor($this->coach), ['antenne' => $this->a['uuid']], $this->req), HttpException::class);
        $this->fails(fn () => $this->ws->workshop($this->actor($this->dirB), $w), HttpException::class);
        $this->fails(fn () => $this->ws->workshop($this->actor($this->coach2), $w), HttpException::class); // pas son atelier
        $this->assertSame($w, $this->ws->workshop($this->actor($this->coach), $w)['uuid']);
        $g1 = $this->guardian($this->child);
        $this->ws->register($dir, $w, $g1, $this->req);
        $this->fails(fn () => $this->ws->register($dir, $w, $g1, $this->req)); // doublon
        $this->fails(fn () => $this->ws->register($this->actor($this->coach), $w, $this->guardian($this->child2), $this->req), HttpException::class);
        $this->fails(fn () => $this->ws->register($this->actor($this->dirB), $w, $this->guardian($this->child2), $this->req), HttpException::class);
        $small = $this->workshop(null, 1);
        $this->ws->register($dir, $small, $g1, $this->req);
        $this->fails(fn () => $this->ws->register($dir, $small, $this->guardian($this->child2), $this->req)); // complet
        $this->ws->cancel($dir, $w, $this->req);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->parent['id']]));
        $this->fails(fn () => $this->ws->register($dir, $w, $this->guardian($this->child2), $this->req)); // annulée
        $this->fails(fn () => $this->ws->cancel($dir, $w, $this->req));
    }

    public function testPortalSelfRegistration(): void
    {
        $w = $this->workshop();
        $base = '/portal/children/' . $this->child['uuid'] . '/coaching';
        $c = $this->client()->loginAs($this->parent);
        $this->assertStringContainsString('Comprendre les routines', $c->get($base)->body);
        $c->post($base . '/' . $w . '/register', []);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE registered_via = 'PORTAL' AND status = 'INSCRIT'"));
        $reg = (string) $this->db->value('SELECT uuid FROM coaching_registrations LIMIT 1');
        $this->assertStringContainsString('Annuler', $this->client()->loginAs($this->parent)->get($base)->body);
        // un autre parent ne peut ni s\'inscrire pour cet enfant ni annuler l\'inscription d\'autrui
        $this->client()->loginAs($this->parent2)->post($base . '/' . $w . '/register', []);
        $this->client()->loginAs($this->parent2)->post('/portal/children/' . $this->child2['uuid'] . '/coaching/' . $reg . '/cancel', []);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE status = 'INSCRIT'"));
        // sans autorité parentale ou sans droit : refusé
        $this->db->execute("UPDATE guardian_permissions SET granted = 0 WHERE child_guardian_id = ? AND permission_code = 'portal.coaching.register'", [$this->link]);
        $w2 = $this->workshop();
        $this->assertContains($this->client()->loginAs($this->parent)->post($base . '/' . $w2 . '/register', [])->status, [302, 403, 404]);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE status = 'INSCRIT'"));
        $this->db->execute("UPDATE guardian_permissions SET granted = 1 WHERE child_guardian_id = ? AND permission_code = 'portal.coaching.register'", [$this->link]);
        $this->client()->loginAs($this->parent)->post($base . '/' . $reg . '/cancel', []);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE status = 'INSCRIT'"));
        // antenne différente : introuvable
        $other = $this->ws->create($this->actor($this->dirB), ['antenne' => $this->b['uuid'], 'title' => 'Autre antenne', 'workshop_date' => gmdate('Y-m-d', strtotime('+5 days')), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 3], $this->req);
        $this->client()->loginAs($this->parent)->post($base . '/' . $other . '/register', []);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE status = 'INSCRIT'"));
    }

    public function testAttendance(): void
    {
        $dir = $this->actor($this->dirA);
        $past = $this->workshop();
        $this->ws->register($dir, $past, $this->guardian($this->child), $this->req);
        $reg = (string) $this->db->value('SELECT uuid FROM coaching_registrations LIMIT 1');
        $this->fails(fn () => $this->ws->record($dir, $past, [$reg => 'PRESENT'], $this->req)); // à venir
        $this->db->execute('UPDATE coaching_workshops SET workshop_date = ? WHERE uuid = ?', [gmdate('Y-m-d'), $past]);
        $this->fails(fn () => $this->ws->record($this->actor($this->coach2), $past, [$reg => 'PRESENT'], $this->req), HttpException::class);
        $this->fails(fn () => $this->ws->record($dir, $past, [$reg => 'RETARD'], $this->req));
        $this->fails(fn () => $this->ws->record($dir, $past, ['inconnu' => 'PRESENT'], $this->req));
        $this->assertSame(1, $this->ws->record($this->actor($this->coach), $past, [$reg => 'PRESENT'], $this->req)); // formateur
        $this->assertSame('PRESENT', $this->db->value('SELECT attendance FROM coaching_registrations WHERE uuid = ?', [$reg]));
        $this->fails(fn () => $this->ws->cancelRegistration($dir, $reg, $this->req)); // appel fait
        $this->fails(fn () => $this->ws->cancel($dir, $past, $this->req));
    }

    public function testFeeAndConnectionLinkValidation(): void
    {
        $dir = $this->actor($this->dirA);
        $base = ['antenne' => $this->a['uuid'], 'title' => 'Formation test', 'workshop_date' => gmdate('Y-m-d', strtotime('+3 days')), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 3];
        foreach (['fee' => '12,5', 'connection_url' => 'http://exemple.test/x', 'connection_url ' => 'javascript:alert(1)'] as $k => $v) {
            $this->fails(fn () => $this->ws->create($dir, [trim($k) => $v] + $base, $this->req));
        }
        $this->fails(fn () => $this->ws->create($dir, ['connection_url' => 'https://exemple.test/' . str_repeat('a', 260)] + $base, $this->req));
        $free = $this->ws->create($dir, $base, $this->req);
        $this->assertSame(0, (int) $this->db->value('SELECT fee FROM coaching_workshops WHERE uuid = ?', [$free]), 'vide = gratuit');
        $paid = $this->ws->create($dir, ['fee' => '15000', 'connection_url' => 'https://visio.exemple.test/salle-1'] + $base, $this->req);
        $this->assertSame(15000, (int) $this->db->value('SELECT fee FROM coaching_workshops WHERE uuid = ?', [$paid]));
        // le lien n\'est visible que des inscrits (portail) et du personnel, jamais dans la liste des formations ouvertes
        $url = '/portal/children/' . $this->child['uuid'] . '/coaching';
        $this->assertStringNotContainsString('visio.exemple.test', $this->client()->loginAs($this->parent)->get($url)->body);
        $this->assertStringContainsString('15 000 FCFA', $this->client()->loginAs($this->parent)->get($url)->body);
        $this->assertStringNotContainsString('visio.exemple.test', $this->client()->loginAs($this->parent2)->get('/portal/children/' . $this->child2['uuid'] . '/coaching')->body);
        $this->client()->loginAs($this->parent)->post("$url/$paid/register", []);
        $this->assertStringContainsString('visio.exemple.test', $this->client()->loginAs($this->parent)->get($url)->body);
        $this->assertStringNotContainsString('visio.exemple.test', $this->client()->loginAs($this->parent2)->get('/portal/children/' . $this->child2['uuid'] . '/coaching')->body, 'autre famille');
        $wk = $this->client()->loginAs($this->dirA)->get("/coaching/workshops/$paid")->body;
        $this->assertStringContainsString('visio.exemple.test', $wk);
        foreach (['print-head', 'print-signatures', 'data-print'] as $n) {
            $this->assertStringContainsString($n, $wk, $n);
        }
    }

    public function testBillingOfPaidWorkshop(): void
    {
        $dir = $this->actor($this->dirA);
        $paid = $this->ws->create($dir, ['antenne' => $this->a['uuid'], 'title' => 'Formation payante', 'workshop_date' => gmdate('Y-m-d', strtotime('+3 days')), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => 3, 'fee' => '15000'], $this->req);
        $free = $this->workshop();
        $g = $this->guardian($this->child);
        $this->ws->register($dir, $paid, $g, $this->req);
        $this->ws->register($dir, $free, $g, $this->req);
        $now = gmdate('Y-m-d H:i:s');
        $payer = Uuid::v4();
        $this->db->insert('payers', ['uuid' => $payer, 'antenne_id' => $this->a['id'], 'type' => 'FAMILLE', 'name' => 'Famille fictive', 'is_active' => 1, 'created_at' => $now]);
        $revenue = (int) $this->db->value("SELECT id FROM accounts WHERE code = '7066'");
        $svc = Uuid::v4();
        $this->db->insert('service_catalog', ['uuid' => $svc, 'code' => 'COA-' . substr($svc, 0, 6), 'label' => 'Formation fictive', 'category' => 'ACTIVITE', 'revenue_account_id' => $revenue, 'is_active' => 1, 'created_at' => $now]);
        $rp = (string) $this->db->value("SELECT r.uuid FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE w.uuid = ?", [$paid]);
        $rf = (string) $this->db->value("SELECT r.uuid FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE w.uuid = ?", [$free]);
        $acc = $this->actor($this->compta);
        $this->assertTrue($acc->can('billing.manage'));
        $this->fails(fn () => $this->ws->bill($dir, $rp, $svc, $payer, $this->req), HttpException::class); // dirA sans billing.manage
        $this->fails(fn () => $this->ws->bill($this->actor($this->coach), $rp, $svc, $payer, $this->req), HttpException::class);
        $this->fails(fn () => $this->ws->bill($acc, $rf, $svc, $payer, $this->req)); // gratuite
        $this->fails(fn () => $this->ws->bill($acc, $rp, Uuid::v4(), $payer, $this->req)); // service inconnu
        $this->assertSame(200, $this->client()->loginAs($this->compta)->get("/coaching/workshops/$paid")->status, 'le comptable voit la formation');
        $this->assertCount(0, $this->svc->cases($acc), 'aucun accès aux dossiers de familles');
        $this->fails(fn () => $this->ws->record($acc, $paid, [$rp => 'PRESENT'], $this->req), HttpException::class);
        $this->fails(fn () => $this->ws->register($acc, $paid, $this->guardian($this->child2), $this->req), HttpException::class);
        $inv = $this->ws->bill($acc, $rp, $svc, $payer, $this->req);
        $this->assertSame('BROUILLON', $this->db->value('SELECT status FROM invoices WHERE uuid = ?', [$inv]));
        $this->assertSame(15000, (int) $this->db->value('SELECT SUM(l.line_total) FROM invoice_lines l JOIN invoices i ON i.id = l.invoice_id WHERE i.uuid = ?', [$inv]));
        $this->fails(fn () => $this->ws->bill($acc, $rp, $svc, $payer, $this->req)); // déjà facturée
        $this->fails(fn () => $this->ws->cancelRegistration($dir, $rp, $this->req)); // facture existante
        $this->fails(fn () => $this->ws->cancelFromPortal(['guardian' => ['id' => (int) $this->db->value('SELECT id FROM guardians WHERE uuid = ?', [$g])]], (int) $this->parent['id'], $rp, $this->req)); // plus d\'annulation en ligne
        $this->fails(fn () => $this->ws->cancel($dir, $paid, $this->req)); // inscriptions facturées
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'coaching.billed'"));
    }

    public function testManagerWhoIsNotTheCoachCannotWriteNotes(): void
    {
        $rp = $this->makeUser('rp@cc.local', ['responsable_pedagogique'], ['CC_A'], self::MFA);
        $uuid = $this->open();
        $this->assertSame($uuid, $this->svc->case($this->actor($rp), $uuid)['uuid']);
        $this->fails(fn () => $this->svc->addNote($this->actor($rp), $uuid, gmdate('Y-m-d'), 'APPEL', 'Gestionnaire coach mais pas responsable', $this->req), HttpException::class);
    }

    public function testPortalRegistrationNeedsParentalAuthority(): void
    {
        $w = $this->workshop();
        $this->db->execute('UPDATE child_guardians SET has_parental_authority = 0 WHERE id = ?', [$this->link]);
        $this->db->execute("UPDATE guardian_permissions SET granted = 1 WHERE child_guardian_id = ? AND permission_code = 'portal.coaching.register'", [$this->link]);
        $this->client()->loginAs($this->parent)->post('/portal/children/' . $this->child['uuid'] . '/coaching/' . $w . '/register', []);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE status = 'INSCRIT'"));
    }

    public function testRoutesAndAccess(): void
    {
        $uuid = $this->open();
        $this->assertSame(200, $this->client()->loginAs($this->coach)->get('/coaching/cases/' . $uuid)->status);
        $this->assertContains($this->client()->loginAs($this->coach2)->get('/coaching/cases/' . $uuid)->status, [403, 404]);
        $this->assertContains($this->client()->loginAs($this->dirB)->get('/coaching/cases/' . $uuid)->status, [403, 404]);
        $this->assertSame(200, $this->client()->loginAs($this->compta)->get('/coaching')->status, 'le comptable voit la page (formations seulement)');
        $this->assertStringNotContainsString('FICTIF', $this->client()->loginAs($this->compta)->get('/coaching')->body, 'aucun dossier de famille');
        $this->assertContains($this->client()->loginAs($this->compta)->get('/coaching/cases/' . $uuid)->status, [403, 404]);
        $this->assertSame(200, $this->client()->loginAs($this->dirA)->get('/coaching')->status);
        $this->assertStringContainsString('Coaching', $this->client()->loginAs($this->dirA)->get('/coaching')->body);
    }
}
