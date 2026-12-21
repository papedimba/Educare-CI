<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use App\Services\SchoolService;
use Tests\TestCase;

/** Phase 3b : emploi du temps, affectation du personnel, notes (centièmes), bulletins. Données fictives. */
final class SchoolTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $teacher;
    private array $teacher2;
    private array $dirA;
    private array $dirB;
    private array $rp;
    private array $sec;
    private array $group;
    private array $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('SC_A');
        $b = $this->makeAntenne('SC_B');
        $this->teacher = $this->makeUser('ens@sc.local', ['enseignant'], ['SC_A'], self::MFA);
        $this->teacher2 = $this->makeUser('ens2@sc.local', ['enseignant'], ['SC_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@sc.local', ['directeur_antenne'], ['SC_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@sc.local', ['directeur_antenne'], ['SC_B'], self::MFA);
        $this->rp = $this->makeUser('rp@sc.local', ['responsable_pedagogique'], ['SC_A']);
        $this->sec = $this->makeUser('sec@sc.local', ['secretaire'], ['SC_A']);
        $now = gmdate('Y-m-d H:i:s');
        $yid = $this->db->insert('school_years', ['uuid' => Uuid::v4(), 'label' => '2097-2098', 'start_date' => '2097-09-01', 'end_date' => '2098-07-31', 'is_current' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $gid = $this->db->insert('classes_groups', ['uuid' => Uuid::v4(), 'antenne_id' => $this->a['id'], 'school_year_id' => $yid, 'name' => 'Classe S', 'kind' => 'CLASSE', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->group = $this->db->one('SELECT * FROM classes_groups WHERE id = ?', [$gid]);
        $cid = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'EC-TST-SC1', 'last_name' => 'SIGMA', 'first_name' => 'Fictif', 'birth_date' => '2017-03-03', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $this->a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $this->child = $this->db->one('SELECT * FROM children WHERE id = ?', [$cid]);
        $this->db->insert('enrollments', ['uuid' => Uuid::v4(), 'child_id' => $cid, 'school_year_id' => $yid, 'antenne_id' => $this->a['id'], 'class_group_id' => $gid, 'kind' => 'INSCRIPTION', 'status' => 'ACTIVE', 'active_key' => 1, 'start_date' => '2000-01-01', 'created_at' => $now]);
        $this->db->insert('class_group_staff', ['class_group_id' => $gid, 'user_id' => $this->teacher['id']]);
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function room(string $name): array
    {
        $id = $this->db->insert('rooms', ['uuid' => Uuid::v4(), 'antenne_id' => $this->a['id'], 'name' => $name, 'is_active' => 1, 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);
        return $this->db->one('SELECT * FROM rooms WHERE id = ?', [$id]);
    }

    private function grade(array $u, string $score, string $subject = 'Mathématiques', string $period = 'T1', string $comment = ''): \App\Core\Response
    {
        return $this->as($u)->post('/school/grades', ['group' => $this->group['uuid'], 'period' => $period, 'subject' => $subject, 'score' => [$this->child['uuid'] => $score], 'comment' => [$this->child['uuid'] => $comment]]);
    }

    public function testScoreParsingUsesIntegersOnly(): void
    {
        $this->assertSame(1450, SchoolService::parseScore('14,5'));
        $this->assertSame(1425, SchoolService::parseScore('14.25'));
        $this->assertSame(1400, SchoolService::parseScore('14'));
        $this->assertSame(1405, SchoolService::parseScore('14.05'));
        $this->assertSame(2000, SchoolService::parseScore('20'));
        foreach (['', 'abc', '-1', '14.123', '1e1', '123', '14,', ' 14 x'] as $bad) {
            $this->assertNull(SchoolService::parseScore($bad), $bad);
        }
        $this->assertSame('14,5', SchoolService::formatScore(1450));
        $this->assertSame('14', SchoolService::formatScore(1400));
        $this->assertSame('14,05', SchoolService::formatScore(1405));
        $this->assertSame('', SchoolService::formatScore(null));
    }

    public function testTimetableConflictsAndStaffAssignment(): void
    {
        $room = $this->room('Salle 7');
        $u = '/school/groups/' . $this->group['uuid'];
        $c = $this->as($this->dirA);
        $slot = ['weekday' => '1', 'start_time' => '08:00', 'end_time' => '09:00', 'subject' => 'Lecture', 'staff' => $this->teacher['uuid'], 'room' => $room['uuid']];
        $this->assertSame(302, $c->post("$u/slots", $slot)->status);
        $rr = $c->post("$u/slots", ['start_time' => '08:30', 'end_time' => '09:30', 'subject' => 'X'] + $slot);
        $this->assertSame(422, $rr->status, 'même classe');
        $this->assertStringContainsString('Conflit', $rr->body, 'le message d\'erreur doit être affiché');
        $this->assertSame(302, $c->post("$u/slots", ['start_time' => '09:00', 'end_time' => '10:00', 'subject' => 'Calcul'] + $slot)->status, 'adjacent permis');
        // autre classe, même intervenant / même salle
        $now = gmdate('Y-m-d H:i:s');
        $g2 = $this->db->insert('classes_groups', ['uuid' => $u2 = Uuid::v4(), 'antenne_id' => $this->a['id'], 'school_year_id' => $this->group['school_year_id'], 'name' => 'Classe T', 'kind' => 'CLASSE', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->assertSame(422, $c->post("/school/groups/$u2/slots", $slot)->status);
        $this->assertSame(422, $c->post("/school/groups/$u2/slots", ['staff' => ''] + $slot)->status, 'même salle');
        $this->assertSame(302, $c->post("/school/groups/$u2/slots", ['staff' => '', 'room' => ''] + $slot)->status);
        $this->assertSame(422, $c->post("$u/slots", ['weekday' => '9'] + $slot)->status);
        $this->assertSame(422, $c->post("$u/slots", ['start_time' => '10:00', 'end_time' => '09:00', 'subject' => 'Y'] + $slot)->status);
        $gp = $this->as($this->teacher)->get($u)->body;
        $this->assertStringContainsString('print-head', $gp);
        $this->assertStringContainsString('data-print', $gp);
        // droits : l'enseignant voit son planning mais ne le modifie pas ; autre antenne / classe non affectée = 404
        $this->assertSame(200, $this->as($this->teacher)->get($u)->status);
        $this->assertSame(403, $this->as($this->teacher)->post("$u/slots", ['weekday' => '3'] + $slot)->status);
        $this->assertSame(404, $this->as($this->teacher2)->get($u)->status);
        $this->assertSame(404, $this->as($this->dirB)->get($u)->status);
        // affectation : closes le trou de l'appel ; hors périmètre refusé
        $this->assertSame(302, $c->post("$u/staff", ['staff' => $this->teacher2['uuid']])->status);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$this->group['id'], $this->teacher2['id']]));
        $this->assertSame(200, $this->as($this->teacher2)->get($u)->status);
        $this->as($this->dirA)->post("$u/staff/" . $this->teacher2['uuid'] . '/remove');
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$this->group['id'], $this->teacher2['id']]));
        $outsider = $this->makeUser('out@sc.local', ['enseignant'], ['SC_B'], self::MFA);
        $this->as($this->dirA)->post("$u/staff", ['staff' => $outsider['uuid']]);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE user_id = ?', [$outsider['id']]));
        $this->assertGreaterThanOrEqual(3, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'timetable.%' OR action LIKE 'group.staff%'"));
    }

    public function testGradesScopeAndStorage(): void
    {
        $r = $this->grade($this->teacher, '14,5', 'Mathématiques', 'T1', 'COMMENTAIRE-FICTIF');
        $this->assertSame(302, $r->status);
        $row = $this->db->one('SELECT * FROM school_grades');
        $this->assertSame(1450, (int) $row['score_x100']);
        $this->assertStringNotContainsString('COMMENTAIRE-FICTIF', (string) $row['comment_enc'], 'commentaire chiffré');
        $gb = $this->as($this->teacher)->get('/school/grades', ['group' => $this->group['uuid'], 'period' => 'T1', 'subject' => 'Mathématiques'])->body;
        $this->assertStringContainsString('COMMENTAIRE-FICTIF', $gb);
        foreach (['print-head', 'print-signatures', 'data-print', 'Feuille de notes'] as $n) {
            $this->assertStringContainsString($n, $gb, $n);
        }
        // mise à jour (pas de doublon)
        $this->grade($this->teacher, '15', 'Mathématiques', 'T1');
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM school_grades'));
        $this->assertSame(1500, (int) $this->db->value('SELECT score_x100 FROM school_grades'));
        // validations
        $this->grade($this->teacher, '21');
        $this->grade($this->teacher, '14.123');
        $this->grade($this->teacher, 'abc');
        $this->assertSame(1500, (int) $this->db->value('SELECT score_x100 FROM school_grades'));
        $this->assertSame(302, $this->grade($this->teacher, '', 'Dessin', 'T1', 'Appréciation seule')->status);
        $this->assertNull($this->db->value("SELECT score_x100 FROM school_grades WHERE subject = 'Dessin'"), 'note facultative');
        // périmètre : enseignant non affecté = 404 ; direction autre antenne = 404 ; secrétariat = 403
        $this->assertSame(404, $this->grade($this->teacher2, '10', 'Maths')->status);
        $this->assertSame(404, $this->as($this->teacher2)->get('/school/grades', ['group' => $this->group['uuid'], 'subject' => 'Mathématiques'])->status);
        $this->assertSame(404, $this->as($this->dirB)->get('/school/grades', ['group' => $this->group['uuid'], 'subject' => 'Mathématiques'])->status);
        $this->assertSame(403, $this->as($this->sec)->get('/school/grades')->status);
        // la direction pédagogique lit et saisit toute classe du périmètre
        $this->assertSame(200, $this->as($this->rp)->get('/school/grades', ['group' => $this->group['uuid'], 'subject' => 'Mathématiques'])->status);
        $this->assertSame(302, $this->grade($this->rp, '16', 'Histoire')->status);
        $this->assertSame(2, (int) $this->db->value("SELECT COUNT(*) FROM school_grades WHERE subject IN ('Histoire','Dessin')"));
        // l'audit ne contient ni note ni commentaire
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'school.grades_saved' AND (after_json LIKE '%COMMENTAIRE-FICTIF%' OR after_json LIKE '%1500%')"));
    }

    public function testReportCardLifecycleAndLocking(): void
    {
        $u = '/school/groups/' . $this->group['uuid'] . '/reports/' . $this->child['uuid'];
        $this->grade($this->teacher, '14', 'Mathématiques');
        // enseignant : appréciation oui, validation/publication non
        $this->assertSame(302, $this->as($this->teacher)->post($u, ['period' => 'T1', 'appreciation' => 'APPRECIATION-FICTIVE'])->status);
        $this->assertStringNotContainsString('APPRECIATION-FICTIVE', (string) $this->db->value('SELECT appreciation_enc FROM report_cards'));
        $this->assertSame(403, $this->as($this->teacher)->post("$u/validate", ['period' => 'T1'])->status);
        $this->assertSame(403, $this->as($this->teacher)->post("$u/publish", ['period' => 'T1', 'publish' => '1', 'reason' => 'Fin de période'])->status);
        // publication impossible tant que non validé
        $this->as($this->rp)->post("$u/publish", ['period' => 'T1', 'publish' => '1', 'reason' => 'Fin de période']);
        $this->assertNull($this->db->value('SELECT published_at FROM report_cards'));
        // validation (sans note pour une autre période : refus)
        $this->as($this->rp)->post("$u/validate", ['period' => 'T2']);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM report_cards WHERE status = 'VALIDE'"));
        $this->as($this->rp)->post("$u/validate", ['period' => 'T1']);
        $this->assertSame('VALIDE', $this->db->value("SELECT status FROM report_cards WHERE period = 'T1'"));
        // verrouillage des notes et de l'appréciation
        $this->grade($this->teacher, '19', 'Mathématiques');
        $this->assertSame(1400, (int) $this->db->value("SELECT score_x100 FROM school_grades WHERE subject = 'Mathématiques'"));
        $this->as($this->teacher)->post($u, ['period' => 'T1', 'appreciation' => 'Modifiée']);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM report_cards WHERE appreciation_enc IS NOT NULL"));
        // publication : motif obligatoire, journalisée ; retrait possible
        $this->as($this->rp)->post("$u/publish", ['period' => 'T1', 'publish' => '1', 'reason' => 'x']);
        $this->assertNull($this->db->value("SELECT published_at FROM report_cards WHERE period = 'T1'"));
        $this->as($this->rp)->post("$u/publish", ['period' => 'T1', 'publish' => '1', 'reason' => 'Remise des bulletins']);
        $this->assertNotNull($this->db->value("SELECT published_at FROM report_cards WHERE period = 'T1'"));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'school.report_published'"));
        $this->as($this->rp)->post("$u/publish", ['period' => 'T1', 'publish' => '0', 'reason' => 'Erreur de saisie']);
        $this->assertNull($this->db->value("SELECT published_at FROM report_cards WHERE period = 'T1'"));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'school.report_unpublished'"));
        // contrainte SQL : jamais de publication d'un brouillon
        $this->expectException(\PDOException::class);
        $this->db->execute("UPDATE report_cards SET status = 'BROUILLON', published_at = NOW() WHERE period = 'T1'");
    }

    public function testReportCardAccessAndXss(): void
    {
        $this->grade($this->teacher, '12', '<script>alert(1)</script>');
        $u = '/school/groups/' . $this->group['uuid'] . '/reports/' . $this->child['uuid'];
        $this->assertSame(404, $this->as($this->teacher2)->get($u, ['period' => 'T1'])->status);
        $this->assertSame(404, $this->as($this->dirB)->get($u, ['period' => 'T1'])->status);
        $this->assertSame(403, $this->as($this->sec)->get($u, ['period' => 'T1'])->status);
        $body = $this->as($this->teacher)->get($u, ['period' => 'T1'])->body;
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
        $this->assertStringContainsString('print-head', $body, 'en-tête imprimable');
        $this->assertStringContainsString('print-signatures', $body, 'signatures imprimables');
        $this->assertDoesNotMatchRegularExpression('/\sstyle=|\sonclick=/', $body, 'pas de style/handler inline (CSP)');
        $this->assertSame(404, $this->as($this->teacher)->get('/school/groups/' . $this->group['uuid'] . '/reports/' . Uuid::v4(), ['period' => 'T1'])->status);
    }
}
