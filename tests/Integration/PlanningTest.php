<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use Tests\TestCase;

/** Phase 3b : rendez-vous, congés, remplacements, garde de planning partagée. Données fictives. */
final class PlanningTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $ortho;
    private array $ortho2;
    private array $dirA;
    private array $dirB;
    private array $sec;
    private array $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('PL_A');
        $this->b = $this->makeAntenne('PL_B');
        $this->ortho = $this->makeUser('ortho@pl.local', ['orthophoniste'], ['PL_A'], self::MFA);
        $this->ortho2 = $this->makeUser('ortho2@pl.local', ['orthophoniste'], ['PL_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@pl.local', ['directeur_antenne'], ['PL_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@pl.local', ['directeur_antenne'], ['PL_B'], self::MFA);
        $this->sec = $this->makeUser('sec@pl.local', ['secretaire'], ['PL_A']);
        $this->child = $this->makeChild($this->a, 'Alpha');
        $this->team($this->child, $this->ortho);
    }

    private function makeChild(array $antenne, string $last): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', [
            'uuid' => Uuid::v4(), 'matricule' => 'EC-TST-' . substr(bin2hex(random_bytes(4)), 0, 5), 'last_name' => strtoupper($last), 'first_name' => 'Fictif',
            'birth_date' => '2017-03-03', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $antenne['id'], 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    private function team(array $child, array $user): void
    {
        $this->db->insert('child_care_team', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'user_id' => $user['id'], 'role_in_care' => 'ORTHOPHONISTE', 'valid_from' => '2000-01-01 00:00:00', 'active_key' => 1, 'added_by' => $user['id']]);
    }

    private function room(array $antenne, string $name): array
    {
        $id = $this->db->insert('rooms', ['uuid' => Uuid::v4(), 'antenne_id' => $antenne['id'], 'name' => $name, 'is_active' => 1, 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);
        return $this->db->one('SELECT * FROM rooms WHERE id = ?', [$id]);
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function apt(array $extra = []): array
    {
        return $extra + ['antenne' => $this->a['uuid'], 'kind' => 'SYNTHESE_EQUIPE', 'starts_at' => '2030-05-06T09:00', 'ends_at' => '2030-05-06T10:00'];
    }

    private function session(array $extra = []): array
    {
        return $extra + ['antenne' => $this->a['uuid'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => '2030-05-06T09:00', 'ends_at' => '2030-05-06T09:45', 'children' => [$this->child['uuid']]];
    }

    // ---------- rendez-vous ----------

    public function testAppointmentCreationAndRules(): void
    {
        $c = $this->as($this->sec);
        $r = $c->post('/planning/appointments', $this->apt(['participants' => [$this->ortho['uuid']], 'note' => 'NOTE-RDV-FICTIVE']));
        $this->assertSame(302, $r->status, $r->body);
        $uuid = basename((string) $r->headers['Location']);
        $raw = (string) $this->db->value('SELECT note_enc FROM appointments WHERE uuid = ?', [$uuid]);
        $this->assertStringNotContainsString('NOTE-RDV-FICTIVE', $raw, 'note chiffrée');
        // organisateur d'office participant ; la note est lisible du participant, pas de la gestion extérieure
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM appointment_participants p JOIN appointments a ON a.id = p.appointment_id WHERE a.uuid = ?', [$uuid]));
        $page = $this->as($this->ortho)->get("/planning/appointments/$uuid")->body;
        $this->assertStringContainsString('print-head', $page);
        $this->assertStringContainsString('print-head', $this->as($this->ortho)->get('/planning/appointments')->body);
        $this->assertStringContainsString('NOTE-RDV-FICTIVE', $page);
        $this->assertDoesNotMatchRegularExpression('/\sstyle=|\sonclick=/', $page, 'pas de style/handler inline (CSP)');
        $dir = $this->as($this->dirA)->get("/planning/appointments/$uuid");
        $this->assertSame(200, $dir->status);
        $this->assertStringNotContainsString('NOTE-RDV-FICTIVE', $dir->body, 'la gestion non participante ne lit pas la note');
        // autre antenne : 404 ; professionnel non invité : 404
        $this->assertSame(404, $this->as($this->dirB)->get("/planning/appointments/$uuid")->status);
        $this->assertSame(404, $this->as($this->ortho2)->get("/planning/appointments/$uuid")->status);
        // règles
        $this->assertSame(422, $c->post('/planning/appointments', $this->apt(['kind' => 'REUNION_PARENTS']))->status, 'enfant obligatoire');
        $this->assertSame(422, $c->post('/planning/appointments', $this->apt(['starts_at' => '2020-01-01T09:00', 'ends_at' => '2020-01-01T10:00']))->status, 'passé');
        $this->assertSame(422, $c->post('/planning/appointments', $this->apt(['antenne' => $this->b['uuid']]))->status, 'hors périmètre');
        $this->assertSame(403, $this->as($this->ortho)->post('/planning/appointments', $this->apt())->status, 'pas de appointments.manage');
        $this->assertSame(302, $c->post('/planning/appointments', $this->apt(['kind' => 'REUNION_PARENTS', 'child' => $this->child['uuid'], 'starts_at' => '2030-05-06T11:00', 'ends_at' => '2030-05-06T12:00']))->status);
    }

    public function testAppointmentsCollideWithSessionsRoomsAndLeaves(): void
    {
        $room = $this->room($this->a, 'Salle R');
        $c = $this->as($this->sec);
        $this->assertSame(302, $this->as($this->ortho)->post('/care/sessions', $this->session(['room' => $room['uuid']]))->status);
        // le professionnel a une séance
        $r = $c->post('/planning/appointments', $this->apt(['participants' => [$this->ortho['uuid']], 'ends_at' => '2030-05-06T09:30']));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('séance', $r->body);
        $this->assertMatchesRegularExpression('#a déjà une séance le \d{2}/05/2030 de \d{2}:\d{2} à \d{2}:\d{2}#u', $r->body, 'qui et quand');
        $this->assertStringContainsString(htmlspecialchars((string) $this->db->value('SELECT display_name FROM users WHERE id = ?', [$this->ortho['id']]), ENT_QUOTES), $r->body);
        // la salle est prise
        $this->assertSame(422, $c->post('/planning/appointments', $this->apt(['room' => $room['uuid']]))->status);
        // rendez-vous puis séance sur la même salle : la garde partagée refuse côté séance aussi
        $this->assertSame(302, $c->post('/planning/appointments', $this->apt(['room' => $room['uuid'], 'starts_at' => '2030-05-06T14:00', 'ends_at' => '2030-05-06T15:00', 'participants' => [$this->ortho['uuid']]]))->status);
        $r = $this->as($this->ortho)->post('/care/sessions', $this->session(['starts_at' => '2030-05-06T14:15', 'ends_at' => '2030-05-06T14:45']));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('rendez-vous', $r->body);
        // l'enfant a un rendez-vous : séance refusée (autre professionnel)
        $this->team($this->child, $this->ortho2);
        $this->assertSame(302, $c->post('/planning/appointments', $this->apt(['kind' => 'BILAN', 'child' => $this->child['uuid'], 'starts_at' => '2030-05-07T09:00', 'ends_at' => '2030-05-07T10:00']))->status);
        $r = $this->as($this->ortho2)->post('/care/sessions', $this->session(['starts_at' => '2030-05-07T09:30', 'ends_at' => '2030-05-07T09:50']));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('enfants', $r->body);
        // congé approuvé : ni séance ni rendez-vous
        $this->db->insert('staff_leaves', ['uuid' => Uuid::v4(), 'user_id' => $this->ortho2['id'], 'from_date' => '2030-06-03', 'to_date' => '2030-06-07', 'kind' => 'CONGE', 'status' => 'APPROUVE', 'created_at' => gmdate('Y-m-d H:i:s')]);
        $r = $this->as($this->ortho2)->post('/care/sessions', $this->session(['starts_at' => '2030-06-04T09:00', 'ends_at' => '2030-06-04T09:45']));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('congé', $r->body);
        $this->assertSame(422, $c->post('/planning/appointments', $this->apt(['participants' => [$this->ortho2['uuid']], 'starts_at' => '2030-06-05T09:00', 'ends_at' => '2030-06-05T10:00']))->status);
    }

    public function testCancelledAppointmentFreesSlot(): void
    {
        $c = $this->as($this->sec);
        $uuid = basename((string) $c->post('/planning/appointments', $this->apt())->headers['Location']);
        $this->assertSame(422, $c->post('/planning/appointments', $this->apt(['participants' => [$this->sec['uuid']]]))->status, 'même organisateur déjà pris');
        $c->post("/planning/appointments/$uuid/cancel");
        $this->assertSame('ANNULE', $this->db->value('SELECT status FROM appointments WHERE uuid = ?', [$uuid]));
        $this->assertSame(302, $c->post('/planning/appointments', $this->apt())->status);
        $this->assertSame(404, $this->as($this->ortho2)->post("/planning/appointments/$uuid/cancel")->status, 'non participant');
    }

    // ---------- congés ----------

    private function leave(array $user, array $extra = []): \App\Core\Response
    {
        return $this->as($user)->post('/planning/leaves', $extra + ['kind' => 'CONGE', 'from_date' => '2030-07-01', 'to_date' => '2030-07-05']);
    }

    public function testLeaveWorkflow(): void
    {
        $r = $this->leave($this->ortho);
        $this->assertSame(302, $r->status, $r->body);
        $uuid = (string) $this->db->value('SELECT uuid FROM staff_leaves ORDER BY id DESC LIMIT 1');
        $this->assertSame(422, $this->leave($this->ortho, ['from_date' => '2030-07-03', 'to_date' => '2030-07-08'])->status, 'chevauchement');
        $this->assertSame(422, $this->leave($this->ortho, ['from_date' => '2030-07-09', 'to_date' => '2030-07-01'])->status, 'dates inversées');
        $this->assertSame(422, $this->leave($this->ortho, ['kind' => 'MALADIE', 'from_date' => '2030-08-01', 'to_date' => '2030-08-02'])->status, 'pas de motif libre/médical');
        // non approuvé : n'empêche pas de planifier
        $this->assertSame(302, $this->as($this->ortho)->post('/care/sessions', $this->session(['starts_at' => '2030-07-02T09:00', 'ends_at' => '2030-07-02T09:45']))->status);
        // on ne décide pas sa propre demande, ni celle d'une autre antenne ; l'intéressé ne peut pas approuver
        $this->assertSame(403, $this->as($this->ortho)->post("/planning/leaves/$uuid/approve")->status);
        $this->assertSame(404, $this->as($this->dirB)->post("/planning/leaves/$uuid/approve")->status);
        $show = $this->as($this->dirA)->get("/planning/leaves/$uuid");
        $this->assertSame(200, $show->status);
        $this->assertStringContainsString('Séances planifiées touchées (1)', $show->body);
        $this->assertSame(302, $this->as($this->dirA)->post("/planning/leaves/$uuid/approve")->status);
        $this->assertSame('APPROUVE', $this->db->value('SELECT status FROM staff_leaves WHERE uuid = ?', [$uuid]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'leave.approuve'"));
        $this->as($this->dirA)->post("/planning/leaves/$uuid/refuse");
        $this->assertSame('APPROUVE', $this->db->value('SELECT status FROM staff_leaves WHERE uuid = ?', [$uuid]), 'décision non rejouable');
        // un directeur ne décide pas sa propre demande
        $this->leave($this->dirA);
        $own = (string) $this->db->value('SELECT uuid FROM staff_leaves WHERE user_id = ? ORDER BY id DESC LIMIT 1', [$this->dirA['id']]);
        $this->assertSame(403, $this->as($this->dirA)->post("/planning/leaves/$own/approve")->status);
        // seul le demandeur annule
        $this->assertSame(404, $this->as($this->ortho2)->post("/planning/leaves/$uuid/cancel")->status);
        $this->as($this->ortho)->post("/planning/leaves/$uuid/cancel");
        $this->assertSame('ANNULE', $this->db->value('SELECT status FROM staff_leaves WHERE uuid = ?', [$uuid]));
    }

    public function testLeaveListIsPrivateToOwnerAndScopedManagers(): void
    {
        $this->leave($this->ortho);
        $uuid = (string) $this->db->value('SELECT uuid FROM staff_leaves ORDER BY id DESC LIMIT 1');
        $this->assertSame(404, $this->as($this->ortho2)->get("/planning/leaves/$uuid")->status);
        $this->assertSame(404, $this->as($this->dirB)->get("/planning/leaves/$uuid")->status);
        $this->assertSame(403, $this->as($this->sec)->post("/planning/leaves/$uuid/approve")->status, 'secrétaire : ne décide pas');
        $this->assertStringContainsString('1 juil. 2030', $this->as($this->dirA)->get('/planning/leaves')->body);
        $this->assertStringNotContainsString('1 juil. 2030', $this->as($this->dirB)->get('/planning/leaves')->body);
    }

    // ---------- remplacement ----------

    public function testReplacementRules(): void
    {
        $r = $this->as($this->ortho)->post('/care/sessions', $this->session());
        $uuid = basename((string) $r->headers['Location']);
        $dir = $this->as($this->dirA);
        // le remplaçant doit être dans l'équipe
        $dir->post("/care/sessions/$uuid/replace", ['therapist' => $this->ortho2['uuid'], 'reason' => 'Absence']);
        $this->assertSame((int) $this->ortho['id'], (int) $this->db->value('SELECT therapist_id FROM therapy_sessions WHERE uuid = ?', [$uuid]));
        $this->team($this->child, $this->ortho2);
        $dir->post("/care/sessions/$uuid/replace", ['therapist' => $this->ortho2['uuid'], 'reason' => '']);
        $this->assertSame((int) $this->ortho['id'], (int) $this->db->value('SELECT therapist_id FROM therapy_sessions WHERE uuid = ?', [$uuid]), 'motif obligatoire');
        $dir->post("/care/sessions/$uuid/replace", ['therapist' => $this->ortho2['uuid'], 'reason' => 'Absence du titulaire']);
        $this->assertSame((int) $this->ortho2['id'], (int) $this->db->value('SELECT therapist_id FROM therapy_sessions WHERE uuid = ?', [$uuid]));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM session_replacements'));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'session.replaced'"));
        // pas par un simple professionnel, pas depuis une autre antenne
        $this->assertSame(403, $this->as($this->ortho2)->post("/care/sessions/$uuid/replace", ['therapist' => $this->ortho['uuid'], 'reason' => 'x'])->status);
        $this->assertSame(404, $this->as($this->dirB)->post("/care/sessions/$uuid/replace", ['therapist' => $this->ortho['uuid'], 'reason' => 'x'])->status);
    }

    // ---------- moindre privilège ----------

    public function testSeederV4LeastPrivilege(): void
    {
        $teacher = $this->makeUser('ens@pl.local', ['enseignant'], ['PL_A'], self::MFA);
        $ac = $this->client()->app->c->get(\App\Services\AccessControl::class);
        foreach (['school.read_all', 'school.report.publish', 'leaves.manage', 'appointments.manage', 'timetable.manage'] as $p) {
            $this->assertFalse($ac->can($teacher['id'], $p), $p);
        }
        foreach (['school.grade', 'school.view', 'leaves.request', 'appointments.view', 'timetable.view'] as $p) {
            $this->assertTrue($ac->can($teacher['id'], $p), $p);
        }
        $this->assertFalse($ac->can($this->sec['id'], 'school.read_all'), 'le secrétariat ne lit pas les notes');
        $this->assertFalse($ac->can($this->ortho['id'], 'appointments.manage'));
        $this->assertFalse($ac->can($this->dirA['id'], 'assessment.templates.manage'));
    }
}
