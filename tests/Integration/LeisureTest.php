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
use App\Services\Leisure\LeisureService;
use Tests\TestCase;

/** Phase 7d : loisirs. Données fictives. */
final class LeisureTest extends TestCase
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
    private LeisureService $svc;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('LE_A');
        $this->b = $this->makeAntenne('LE_B');
        $this->dirA = $this->makeUser('dir.a@lei.local', ['directeur_antenne'], ['LE_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@lei.local', ['directeur_antenne'], ['LE_B'], self::MFA);
        $this->teacher = $this->makeUser('ens@lei.local', ['enseignant'], ['LE_A'], self::MFA);
        $this->other = $this->makeUser('ens2@lei.local', ['enseignant'], ['LE_A'], self::MFA);
        $this->compta = $this->makeUser('compta@lei.local', ['comptable'], ['LE_A'], self::MFA);
        $this->child = $this->child('LE-1', $this->a);
        $this->child2 = $this->child('LE-2', $this->a);
        [$this->parent, $this->link] = $this->parent('p1@lei.local', $this->child);
        [$this->parent2] = $this->parent('p2@lei.local', $this->child2);
        $this->svc = $this->client()->app->c->get(LeisureService::class);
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

    private function event(array $over = []): string
    {
        return $this->svc->create($this->actor($this->dirA), $over + ['antenne' => $this->a['uuid'], 'title' => 'Sortie ' . Uuid::v4(), 'kind' => 'SORTIE', 'event_date' => gmdate('Y-m-d'), 'start_time' => '09:00', 'end_time' => '12:00', 'capacity' => '5', 'location' => 'Parc'], $this->req);
    }

    private function regUuid(array $child): string
    {
        return (string) $this->db->value("SELECT uuid FROM leisure_registrations WHERE child_id = ? AND status = 'INSCRIT' ORDER BY id DESC LIMIT 1", [$child['id']]);
    }

    public function testVisibilityIsLimitedToAssignedEvents(): void
    {
        $e = $this->event();
        $e2 = $this->event();
        $this->svc->assignStaff($this->actor($this->dirA), $e, $this->teacher['uuid'], $this->req);
        $this->assertCount(1, $this->svc->events($this->actor($this->teacher)));
        $this->assertCount(2, $this->svc->events($this->actor($this->dirA)));
        $this->assertSame(200, $this->client()->loginAs($this->teacher)->get("/leisure/events/$e")->status);
        $this->assertSame(404, $this->client()->loginAs($this->teacher)->get("/leisure/events/$e2")->status);
        $this->assertSame(404, $this->client()->loginAs($this->other)->get("/leisure/events/$e")->status);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/leisure/events/$e")->status, 'autre antenne');
        $this->assertSame(403, $this->client()->loginAs($this->compta)->get('/leisure')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->post('/leisure/events', [])->status);
        $this->fails(fn () => $this->svc->create($this->actor($this->dirB), ['antenne' => $this->a['uuid'], 'title' => 'Hors périmètre', 'kind' => 'FETE', 'event_date' => gmdate('Y-m-d'), 'start_time' => '09:00', 'end_time' => '10:00', 'capacity' => '3'], $this->req));
        $this->fails(fn () => $this->event(['event_date' => gmdate('Y-m-d', strtotime('-1 day'))]));
        $this->fails(fn () => $this->event(['end_time' => '08:00']));
        $this->fails(fn () => $this->event(['kind' => 'X']));
        $this->fails(fn () => $this->svc->assignStaff($this->actor($this->dirA), $e, $this->compta['uuid'], $this->req)); // sans leisure.animate
        $this->fails(fn () => $this->svc->assignStaff($this->actor($this->teacher), $e, $this->other['uuid'], $this->req), HttpException::class);
    }

    public function testRegistrationRules(): void
    {
        $d = $this->actor($this->dirA);
        $e = $this->event(['capacity' => '1']);
        $this->fails(fn () => $this->svc->register($d, $e, $this->child('LE-B', $this->b)['uuid'], $this->req)); // autre antenne
        $this->svc->register($d, $e, $this->child['uuid'], $this->req);
        $this->fails(fn () => $this->svc->register($d, $e, $this->child['uuid'], $this->req)); // doublon
        $this->fails(fn () => $this->svc->register($d, $e, $this->child2['uuid'], $this->req)); // capacité
        $this->fails(fn () => $this->svc->register($this->actor($this->teacher), $e, $this->child2['uuid'], $this->req), HttpException::class);
        $this->svc->cancelRegistration($d, $this->regUuid($this->child), $this->req);
        $this->svc->register($d, $e, $this->child2['uuid'], $this->req); // place libérée
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Loisirs'", [$this->parent2['id']]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Loisirs'", [$this->parent['id']]));
        $past = $this->event();
        $this->db->execute('UPDATE leisure_events SET event_date = ? WHERE uuid = ?', [gmdate('Y-m-d', strtotime('-2 days')), $past]);
        $this->fails(fn () => $this->svc->register($d, $past, $this->child['uuid'], $this->req));
    }

    public function testAuthorizationGatesPresence(): void
    {
        $d = $this->actor($this->dirA);
        $t = $this->actor($this->teacher);
        $e = $this->event();
        $this->svc->assignStaff($d, $e, $this->teacher['uuid'], $this->req);
        $this->svc->register($d, $e, $this->child['uuid'], $this->req);
        $this->svc->register($d, $e, $this->child2['uuid'], $this->req);
        $r1 = $this->regUuid($this->child);
        $r2 = $this->regUuid($this->child2);
        $this->fails(fn () => $this->svc->record($t, $e, [$r1 => 'PRESENT'], $this->req)); // autorisation en attente
        $this->assertSame(1, $this->svc->record($t, $e, [$r1 => 'ABSENT'], $this->req));
        $link1 = (string) $this->db->value('SELECT uuid FROM child_guardians WHERE id = ?', [$this->link]);
        $this->fails(fn () => $this->svc->authorize($t, $r1, 'OBTENUE', $link1, $this->req), HttpException::class); // encadrant seul : pas d'autorisation
        $link2 = (string) $this->db->value('SELECT uuid FROM child_guardians WHERE child_id = ?', [$this->child2['id']]);
        $this->fails(fn () => $this->svc->authorize($d, $r1, 'OBTENUE', $link2, $this->req)); // responsable d'un autre enfant
        $this->fails(fn () => $this->svc->authorize($d, $r1, 'PEUT-ETRE', $link1, $this->req));
        $this->fails(fn () => $this->svc->authorize($d, $r1, 'OBTENUE', $link1, $this->req)); // appel déjà fait
        // lien sans autorité parentale, puis lien terminé : refusés
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'TIERS', 'first_name' => 'T', 'phone' => '+22500000001', 'email' => 'tiers@lei.local', 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $weak = Uuid::v4();
        $this->db->insert('child_guardians', ['uuid' => $weak, 'child_id' => $this->child2['id'], 'guardian_id' => $gid, 'relationship' => 'AUTRE', 'has_parental_authority' => 0, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => gmdate('Y-m-d H:i:s')]);
        $this->fails(fn () => $this->svc->authorize($d, $r2, 'OBTENUE', $weak, $this->req));
        $this->db->execute('UPDATE child_guardians SET has_parental_authority = 1, valid_to = ?, active_key = NULL WHERE uuid = ?', [gmdate('Y-m-d H:i:s'), $weak]);
        $this->fails(fn () => $this->svc->authorize($d, $r2, 'OBTENUE', $weak, $this->req));
        $this->svc->authorize($d, $r2, 'REFUSEE', $this->db->value('SELECT uuid FROM child_guardians WHERE child_id = ?', [$this->child2['id']]), $this->req);
        $this->fails(fn () => $this->svc->record($t, $e, [$r2 => 'PRESENT'], $this->req)); // refusée
        $this->svc->authorize($d, $r2, 'OBTENUE', $link2, $this->req);
        $this->assertSame(1, $this->svc->record($t, $e, [$r2 => 'PRESENT'], $this->req));
        $this->fails(fn () => $this->svc->record($this->actor($this->other), $e, [$r2 => 'PRESENT'], $this->req), HttpException::class);
        $this->fails(fn () => $this->svc->record($t, $e, ['inconnu' => 'ABSENT'], $this->req));
        $this->fails(fn () => $this->svc->cancelRegistration($d, $r2, $this->req)); // appel fait
        $this->fails(fn () => $this->svc->cancel($d, $e, $this->req));
        // événement sans autorisation exigée
        $free = $this->event(['needs_authorization' => '0']);
        $this->svc->assignStaff($d, $free, $this->teacher['uuid'], $this->req);
        $this->svc->register($d, $free, $this->child['uuid'], $this->req);
        $this->assertSame(1, $this->svc->record($t, $free, [$this->regUuid($this->child) => 'PRESENT'], $this->req));
        // événement à venir : pas d'appel
        $future = $this->event(['event_date' => gmdate('Y-m-d', strtotime('+3 days')), 'needs_authorization' => '0']);
        $this->svc->assignStaff($d, $future, $this->teacher['uuid'], $this->req);
        $this->svc->register($d, $future, $this->child['uuid'], $this->req);
        $this->fails(fn () => $this->svc->record($t, $future, [$this->regUuid($this->child) => 'PRESENT'], $this->req));
        try {
            $this->db->execute("UPDATE leisure_registrations SET authorization_status = 'OBTENUE', authorization_link_id = NULL WHERE uuid = ?", [$r1]);
            $this->fail('CHECK SQL attendu');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
    }

    public function testParentPortalSeesOnlyOwnRegistrations(): void
    {
        $d = $this->actor($this->dirA);
        $e = $this->event(['title' => 'FETE-FICTIVE-PARC', 'event_date' => gmdate('Y-m-d', strtotime('+5 days'))]);
        $other = $this->event(['title' => 'AUTRE-EVENEMENT-FICTIF', 'event_date' => gmdate('Y-m-d', strtotime('+5 days'))]);
        $this->svc->register($d, $e, $this->child['uuid'], $this->req);
        $this->svc->register($d, $other, $this->child2['uuid'], $this->req);
        $url = '/portal/children/' . $this->child['uuid'] . '/leisure';
        $res = $this->client()->loginAs($this->parent)->get($url);
        $this->assertSame(200, $res->status);
        $this->assertStringContainsString('FETE-FICTIVE-PARC', $res->body);
        $this->assertStringNotContainsString('AUTRE-EVENEMENT-FICTIF', $res->body, 'inscription d\'un autre enfant');
        $this->assertStringContainsString('En attente', $res->body);
        $this->assertContains($this->client()->loginAs($this->parent2)->get($url)->status, [403, 404], 'autre famille');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE user_id = ? AND resource = 'portal.leisure'", [$this->parent['id']]));
        $this->svc->cancel($d, $e, $this->req);
        $this->assertSame(2, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Loisirs'", [$this->parent['id']]), 'annulation notifiée');
        $this->db->execute("UPDATE guardian_permissions SET granted = 0 WHERE child_guardian_id = ? AND permission_code = 'portal.leisure.view'", [$this->link]);
        $this->assertContains($this->client()->loginAs($this->parent)->get($url)->status, [403, 404]);
    }
}
