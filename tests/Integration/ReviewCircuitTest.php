<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use App\Services\ClinicalService;
use App\Services\GuardianService;
use Tests\TestCase;

/** Phase 5b : circuit séance (brouillon → relecture → publication), réponses des parents, synthèse, tableau de bord, notifications. Données fictives. */
final class ReviewCircuitTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $ortho;
    private array $dirA;
    private array $dirB;
    private array $dg;
    private array $resp;
    private array $compta;
    private array $admin;
    private array $child;
    private array $pA;
    private array $pCo;
    private array $pOther;
    private int $linkA;
    private int $hour = 7;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('RC_A');
        $this->b = $this->makeAntenne('RC_B');
        $this->ortho = $this->makeUser('ortho@rc.local', ['orthophoniste'], ['RC_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@rc.local', ['directeur_antenne'], ['RC_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@rc.local', ['directeur_antenne'], ['RC_B'], self::MFA);
        $this->dg = $this->makeUser('dg@rc.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->resp = $this->makeUser('resp@rc.local', ['responsable_departement'], ['RC_A'], self::MFA);
        $this->compta = $this->makeUser('compta@rc.local', ['comptable'], ['RC_A'], self::MFA);
        $this->admin = $this->makeUser('admin@rc.local', ['administrateur'], ['ALL'], self::MFA);
        $now = gmdate('Y-m-d H:i:s');
        $cid = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'RC-1', 'last_name' => 'FICTIF', 'first_name' => 'Alpha', 'birth_date' => '2016-02-02', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $this->a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $this->child = $this->db->one('SELECT * FROM children WHERE id = ?', [$cid]);
        $this->db->insert('child_care_team', ['uuid' => Uuid::v4(), 'child_id' => $cid, 'user_id' => $this->ortho['id'], 'role_in_care' => 'ORTHOPHONISTE', 'valid_from' => '2000-01-01 00:00:00', 'active_key' => 1, 'added_by' => $this->ortho['id']]);
        [$this->pA, $this->linkA] = $this->parent('pa@rc.local', true);
        [$this->pCo] = $this->parent('pco@rc.local', true);
        $other = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'RC-2', 'last_name' => 'FICTIF', 'first_name' => 'Beta', 'birth_date' => '2016-02-02', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $this->b['id'], 'created_at' => $now, 'updated_at' => $now]);
        [$this->pOther] = $this->parent('pother@rc.local', true, $this->db->one('SELECT * FROM children WHERE id = ?', [$other]));
    }

    /** @return array{0:array<string,mixed>,1:int} */
    private function parent(string $email, bool $authority, ?array $child = null): array
    {
        $child ??= $this->child;
        $now = gmdate('Y-m-d H:i:s');
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => substr($email, 0, 5), 'phone' => '+22500000000', 'email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => $authority ? 1 : 0, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions($authority, false) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $user = $this->makeUser($email, ['parent'], [], ['user_type' => 'GUARDIAN']);
        $this->db->update('guardians', ['user_id' => $user['id']], ['id' => $gid]);
        return [$user, $link];
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function url(string $s = ''): string
    {
        return '/care/children/' . $this->child['uuid'] . $s;
    }

    private function seance(array $extra = [], int $expect = 302): string
    {
        $day = gmdate('Y-m-d', time() - 86400);
        $sess = basename((string) $this->as($this->ortho)->post('/care/sessions', ['antenne' => $this->a['uuid'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => $day . sprintf('T%02d:00', $this->hour), 'ends_at' => $day . sprintf('T%02d:45', $this->hour++), 'children' => [$this->child['uuid']]])->headers['Location']);
        $this->as($this->ortho)->post("/care/sessions/$sess/complete", ['attendance' => [$this->child['uuid'] => 'PRESENT']]);
        $r = $this->as($this->ortho)->post($this->url('/records'), $extra + [
            'session' => $sess, 'kind' => 'SEANCE', 'title' => 'Séance fictive', 'text' => 'OBS-FICTIVE', 'visibility' => 'TEAM',
            'objectives' => 'Obj', 'activities' => 'Act', 'participation' => 'Bonne', 'progress' => 'PROGRES-FICTIF', 'difficulties' => 'Diff', 'recommendations' => 'Reco', 'next_objectives' => 'Suite',
        ]);
        $this->assertSame($expect, $r->status, $r->body);
        return (string) $this->db->value('SELECT uuid FROM clinical_records ORDER BY id DESC LIMIT 1');
    }

    private function st(string $uuid): string
    {
        return (string) $this->db->value('SELECT status FROM clinical_records WHERE uuid = ?', [$uuid]);
    }

    private function published(): string
    {
        $rec = $this->seance();
        $this->as($this->ortho)->post($this->url("/records/$rec/submit"));
        $this->as($this->dirA)->post($this->url("/records/$rec/review"), ['decision' => 'approve']);
        $this->as($this->ortho)->post($this->url("/records/$rec/share"), ['share' => '1', 'reason' => 'Restitution aux parents']);
        return $rec;
    }

    // ---- circuit ----

    public function testSeanceStartsAsDraftAndAuthorCannotValidateIt(): void
    {
        $this->seance(['validate_now' => '1'], 422);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM clinical_records'), 'pas de validation immédiate pour une séance');
        $rec = $this->seance();
        $this->assertSame('BROUILLON', $this->st($rec));
        $this->as($this->ortho)->post($this->url("/records/$rec/validate"));
        $this->assertSame('BROUILLON', $this->st($rec), 'pas d\'auto-validation');
        $this->assertSame(302, $this->as($this->ortho)->post($this->url("/records/$rec/submit"))->status);
        $this->assertSame('SOUMIS', $this->st($rec));
        // l'auteur ne relit pas son propre compte rendu
        $this->as($this->ortho)->post($this->url("/records/$rec/review"), ['decision' => 'approve']);
        $this->assertSame('SOUMIS', $this->st($rec));
        $this->assertNull($this->db->value('SELECT validated_by FROM clinical_records WHERE uuid = ?', [$rec]));
    }

    public function testReviewerApprovesOrReturnsWithMandatoryReason(): void
    {
        $rec = $this->seance();
        $this->as($this->ortho)->post($this->url("/records/$rec/submit"));
        $this->mailer->sent = [];
        $r = $this->as($this->dirA)->post($this->url("/records/$rec/review"), ['decision' => 'return', 'reason' => '']);
        $this->assertSame(302, $r->status, 'refus signalé par message, aucun changement');
        $this->assertSame('SOUMIS', $this->st($rec));
        $this->as($this->dirA)->post($this->url("/records/$rec/review"), ['decision' => 'return', 'reason' => 'Préciser les objectifs']);
        $this->assertSame('BROUILLON', $this->st($rec));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject LIKE 'Compte rendu renvoy%'", [$this->ortho['id']]));
        $this->as($this->ortho)->post($this->url("/records/$rec/submit"));
        $this->as($this->dirA)->post($this->url("/records/$rec/review"), ['decision' => 'approve']);
        $this->assertSame('VALIDE', $this->st($rec));
        $this->assertSame((int) $this->dirA['id'], (int) $this->db->value('SELECT validated_by FROM clinical_records WHERE uuid = ?', [$rec]));
        $this->assertSame(4, (int) $this->db->value('SELECT COUNT(*) FROM clinical_review_log WHERE record_id = (SELECT id FROM clinical_records WHERE uuid = ?)', [$rec]));
    }

    public function testSqlConstraintBlocksSelfValidation(): void
    {
        $rec = $this->seance();
        $this->expectException(\PDOException::class);
        $this->db->execute("UPDATE clinical_records SET validated_by = author_id, status = 'VALIDE' WHERE uuid = ?", [$rec]);
    }

    public function testSubmittedRecordHiddenFromNonReviewersAndOtherAntenne(): void
    {
        $rec = $this->seance();
        $this->as($this->ortho)->post($this->url("/records/$rec/submit"));
        $this->assertSame(404, $this->as($this->dirB)->get($this->url("/records/$rec"))->status, 'autre antenne');
        $this->assertSame(404, $this->as($this->dirB)->post($this->url("/records/$rec/review"), ['decision' => 'approve'])->status);
        $this->assertSame('SOUMIS', $this->st($rec));
        $this->assertSame(403, $this->as($this->compta)->post($this->url("/records/$rec/review"), ['decision' => 'approve'])->status);
        $this->assertSame(200, $this->as($this->dirA)->get('/care/review')->status);
        $this->assertStringContainsString('Séance fictive', $this->as($this->dirA)->get('/care/review')->body);
        $this->assertSame(403, $this->as($this->compta)->get('/care/review')->status);
    }

    public function testReviewersAreNotifiedOnSubmission(): void
    {
        $rec = $this->seance();
        $this->as($this->ortho)->post($this->url("/records/$rec/submit"));
        $n = (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->dirA['id']]);
        $this->assertGreaterThanOrEqual(1, $n);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->dirB['id']]), 'autre antenne non notifiée');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE channel = 'PORTAL' AND (body LIKE '%FICTIF%' OR body LIKE '%PROGRES-FICTIF%')"), 'notification générique');
    }

    // ---- portail : lecture, confirmation, réponse ----

    public function testParentReadsConfirmsAndRepliesPrivately(): void
    {
        $rec = $this->published();
        $base = "/portal/children/{$this->child['uuid']}/followups/$rec";
        $r = $this->as($this->pA)->get($base);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('PROGRES-FICTIF', $r->body);
        $this->assertSame(302, $this->as($this->pA)->post("$base/read")->status);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM record_reads'));
        $this->assertSame(302, $this->as($this->pA)->post("$base/reply", ['kind' => 'DOMICILE', 'body' => 'MESSAGE-PARENT-A'])->status);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject LIKE 'Réponse%'", [$this->ortho['id']]));
        $this->assertStringNotContainsString('MESSAGE-PARENT-A', (string) $this->db->value('SELECT body_enc FROM record_replies'), 'chiffré');
        // le co-responsable ne voit pas la réponse de A, mais voit le compte rendu
        $co = $this->as($this->pCo)->get($base);
        $this->assertSame(200, $co->status);
        $this->assertStringNotContainsString('MESSAGE-PARENT-A', $co->body);
        // un parent d'un autre enfant n'atteint rien
        $this->assertSame(404, $this->as($this->pOther)->get($base)->status);
        $this->assertSame(404, $this->as($this->pOther)->post("$base/reply", ['kind' => 'REPONSE', 'body' => 'x'])->status);
        // le professionnel voit l'échange dans le dossier
        $show = $this->as($this->ortho)->get($this->url("/records/$rec"));
        $this->assertStringContainsString('MESSAGE-PARENT-A', $show->body);
    }

    public function testReplyRequiresPermissionAndValidInput(): void
    {
        $rec = $this->published();
        $base = "/portal/children/{$this->child['uuid']}/followups/$rec";
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE guardian_permissions SET valid_to = ? WHERE child_guardian_id = ? AND permission_code = ? AND valid_to IS NULL', [$now, $this->linkA, 'portal.followups.reply']);
        $this->assertSame(403, $this->as($this->pA)->post("$base/reply", ['kind' => 'REPONSE', 'body' => 'x'])->status);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM record_replies'));
        $this->db->insert('guardian_permissions', ['child_guardian_id' => $this->linkA, 'permission_code' => 'portal.followups.reply', 'granted' => 1, 'valid_from' => gmdate('Y-m-d H:i:s', time() + 0)]);
        $this->assertSame(422, $this->as($this->pA)->post("$base/reply", ['kind' => 'BIDON', 'body' => 'x'])->status);
        $this->assertSame(422, $this->as($this->pA)->post("$base/reply", ['kind' => 'REPONSE', 'body' => ''])->status);
    }

    public function testUnsharedOrUnvalidatedRecordIsNotReachableByParent(): void
    {
        $draft = $this->seance();
        $base = "/portal/children/{$this->child['uuid']}/followups/";
        $this->assertSame(404, $this->as($this->pA)->get($base . $draft)->status);
        $this->as($this->ortho)->post($this->url("/records/$draft/submit"));
        $this->as($this->dirA)->post($this->url("/records/$draft/review"), ['decision' => 'approve']);
        $this->assertSame(404, $this->as($this->pA)->get($base . $draft)->status, 'validé mais non partagé');
    }

    // ---- synthèse ----

    public function testPeriodBoundsAndSummaryAccess(): void
    {
        $this->assertSame(['2026-10-01', '2026-12-31'], array_slice(array_values(ClinicalService::periodBounds('quarter', '2026-11-15')), 0, 2));
        $this->published();
        $r = $this->as($this->ortho)->get($this->url('/summary'), ['preset' => 'month']);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('PROGRES-FICTIF', $r->body);
        $this->assertGreaterThanOrEqual(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE child_id = ? AND resource = 'clinical.summary'", [$this->child['id']]));
        $this->assertSame(404, $this->as($this->dirB)->get($this->url('/summary'))->status);
        $this->assertSame(403, $this->as($this->compta)->get($this->url('/summary'))->status);
    }

    // ---- tableau de bord direction ----

    public function testDirectionDashboardIsScopedAndHidesFinanceWithoutPermission(): void
    {
        $this->assertSame(200, $this->as($this->dirA)->get('/direction')->status);
        $this->assertSame(200, $this->as($this->dg)->get('/direction')->status);
        $this->assertSame(200, $this->as($this->resp)->get('/direction')->status);
        $this->assertSame(403, $this->as($this->compta)->get('/direction')->status);
        $this->assertSame(403, $this->as($this->ortho)->get('/direction')->status);
        $this->assertSame(403, $this->as($this->pA)->get('/direction')->status);
        $body = $this->as($this->resp)->get('/direction')->body;
        $this->assertStringNotContainsString('Encaissements', $body);
    }

    // ---- notifications ----

    public function testEmailPreferenceAndNotificationHistory(): void
    {
        $rec = $this->published();
        $base = "/portal/children/{$this->child['uuid']}/followups/$rec";
        $this->assertSame(302, $this->as($this->ortho)->post('/notifications/preferences', ['email' => '0'])->status);
        $before = (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'EMAIL'", [$this->ortho['id']]);
        $this->as($this->pA)->post("$base/reply", ['kind' => 'REPONSE', 'body' => 'Merci']);
        $this->assertSame($before, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'EMAIL'", [$this->ortho['id']]), 'e-mail désactivé');
        $this->as($this->ortho)->post('/notifications/preferences', ['email' => '1']);
        $this->as($this->pA)->post("$base/reply", ['kind' => 'REPONSE', 'body' => 'Merci encore']);
        $this->assertSame($before + 1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'EMAIL'", [$this->ortho['id']]));
        $page = $this->as($this->ortho)->get('/notifications');
        // la fenêtre de la cloche est présente sur les pages, avec le lien vers la liste complète
        $home = $this->as($this->ortho)->get('/')->body;
        $this->assertStringContainsString('bell-panel', $home);
        $this->assertStringContainsString('Voir toutes les notifications', $home);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Réponse', $page->body);
        // le parent ne voit pas les notifications d'un autre
        $this->assertStringNotContainsString('Réponse d\'un parent', $this->as($this->pOther)->get('/notifications')->body);
    }

    // ---- moindre privilège ----

    public function testLeastPrivilegeForAdminAndDirectionAssistant(): void
    {
        $assistant = $this->makeUser('assist@rc.local', ['assistant_direction'], ['RC_A'], self::MFA);
        $rec = $this->seance();
        $this->as($this->ortho)->post($this->url("/records/$rec/submit"));
        foreach ([$this->admin, $assistant] as $u) {
            $this->assertSame(403, $this->as($u)->get('/care/review')->status);
            $this->assertSame(403, $this->as($u)->get('/direction')->status);
            $this->assertNotSame(200, $this->as($u)->get($this->url("/records/$rec"))->status);
        }
        $perms = $this->db->all("SELECT p.code FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id WHERE r.code = 'administrateur'");
        $codes = array_column($perms, 'code');
        $this->assertNotContains('clinical.review', $codes);
        $this->assertNotContains('clinical.read', $codes);
    }
}
