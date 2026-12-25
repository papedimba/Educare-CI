<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Request;
use App\Core\Uuid;
use App\Services\GuardianService;
use App\Services\Portal\NotificationService;
use App\Services\Portal\PortalService;
use Tests\TestCase;

/** Phase 5 : portail parents. Données fictives. Aucun parent ne doit atteindre l'enfant d'un autre ni du contenu non partagé. */
final class PortalTest extends TestCase
{
    private const PW = 'Phrase-Portail-Fictive-2026';
    private array $antA;
    private array $antB;
    private array $secA;
    private array $secB;
    private array $childA;
    private array $childB;
    private array $pA;   // parent de l'enfant A (autorité + financier)
    private array $pB;   // parent de l'enfant B
    private int $linkA;
    private int $linkB;

    protected function setUp(): void
    {
        parent::setUp();
        $mfa = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
        $this->antA = $this->makeAntenne('PT_A');
        $this->antB = $this->makeAntenne('PT_B');
        $this->secA = $this->makeUser('sec.a@pt.local', ['secretaire'], ['PT_A'], $mfa);
        $this->secB = $this->makeUser('sec.b@pt.local', ['secretaire'], ['PT_B'], $mfa);
        $this->childA = $this->makeChild('PT-A1', $this->antA);
        $this->childB = $this->makeChild('PT-B1', $this->antB);
        [$this->pA, $this->linkA] = $this->makeParent('parent.a@pt.local', $this->childA, true, true);
        [$this->pB, $this->linkB] = $this->makeParent('parent.b@pt.local', $this->childB, true, true);
    }

    private function makeChild(string $mat, array $ant): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => $mat, 'last_name' => 'FICTIF', 'first_name' => $mat, 'birth_date' => '2016-02-02', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $ant['id'], 'created_at' => $now, 'updated_at' => $now]);
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    /** @return array{0:array<string,mixed>,1:int} compte parent + id du lien */
    private function makeParent(string $email, array $child, bool $authority, bool $financial, bool $withAccount = true): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => substr($email, 0, 8), 'phone' => '+22500000000', 'email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => $authority ? 1 : 0, 'is_financial_responsible' => $financial ? 1 : 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions($authority, $financial) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $user = null;
        if ($withAccount) {
            $user = $this->makeUser($email, ['parent'], [], ['user_type' => 'GUARDIAN']);
            $this->db->update('guardians', ['user_id' => $user['id']], ['id' => $gid]);
        }
        return [$user ?? ['id' => 0, 'guardian_id' => $gid], $link];
    }

    private function setPerm(int $linkId, string $code, bool $granted): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE guardian_permissions SET valid_to = ? WHERE child_guardian_id = ? AND permission_code = ? AND valid_to IS NULL', [$now, $linkId, $code]);
        $this->db->insert('guardian_permissions', ['child_guardian_id' => $linkId, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
    }

    private function record(array $child, string $vis, string $kind = 'OBSERVATION', string $status = 'VALIDE', string $title = 'Titre fictif'): void
    {
        $crypto = $this->client()->app->c->get(Crypto::class);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('clinical_records', [
            'uuid' => Uuid::v4(), 'child_id' => $child['id'], 'kind' => $kind, 'occurred_at' => $now, 'author_id' => $this->secA['id'], 'visibility' => $vis, 'status' => $status,
            'content_enc' => $crypto->encrypt(json_encode(['title' => $title, 'text' => 'TEXTE-' . $title]), 'clinical'), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    // ---- invitation et activation ----

    public function testInvitationActivationIsSingleUseAndCreatesGuardianAccount(): void
    {
        [, $linkId] = $this->makeParent('nouveau@pt.local', $this->childA, true, false, false);
        $linkUuid = (string) $this->db->value('SELECT uuid FROM child_guardians WHERE id = ?', [$linkId]);
        $r = $this->client()->loginAs($this->secA)->post("/children/{$this->childA['uuid']}/guardians/$linkUuid/invite");
        $this->assertSame(302, $r->status);
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('nouveau@pt.local', $this->mailer->sent[0]['to']);
        preg_match('#/portal/activate/([0-9a-f]{64})#', $this->mailer->sent[0]['body'], $m);
        $token = $m[1];
        $this->assertNotSame($token, (string) $this->db->value('SELECT token_hash FROM guardian_invitations'), 'jeton stocké haché');

        $bad = $this->client()->post("/portal/activate/$token", ['password' => 'court', 'password_confirm' => 'court']);
        $this->assertSame(422, $bad->status);
        $ok = $this->client()->post("/portal/activate/$token", ['password' => self::PW, 'password_confirm' => self::PW]);
        $this->assertSame(302, $ok->status);
        $u = $this->db->one("SELECT * FROM users WHERE email = 'nouveau@pt.local'");
        $this->assertSame('GUARDIAN', $u['user_type']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.code = ?', [$u['id'], 'parent']));
        $this->assertSame((int) $u['id'], (int) $this->db->value('SELECT user_id FROM guardians WHERE email = ?', ['nouveau@pt.local']));
        // usage unique
        $again = $this->client()->post("/portal/activate/$token", ['password' => self::PW, 'password_confirm' => self::PW]);
        $this->assertSame(422, $again->status);
        $this->assertSame(410, $this->client()->get("/portal/activate/$token")->status);
    }

    public function testExpiredInvitationRefusedAndWrongAntenneCannotInvite(): void
    {
        [, $linkId] = $this->makeParent('exp@pt.local', $this->childA, true, false, false);
        $linkUuid = (string) $this->db->value('SELECT uuid FROM child_guardians WHERE id = ?', [$linkId]);
        // secrétaire d'une autre antenne : 404, aucun e-mail
        $r = $this->client()->loginAs($this->secB)->post("/children/{$this->childA['uuid']}/guardians/$linkUuid/invite");
        $this->assertSame(404, $r->status);
        $this->assertCount(0, $this->mailer->sent);
        $this->client()->loginAs($this->secA)->post("/children/{$this->childA['uuid']}/guardians/$linkUuid/invite");
        preg_match('#/portal/activate/([0-9a-f]{64})#', $this->mailer->sent[0]['body'], $m);
        $this->db->execute("UPDATE guardian_invitations SET expires_at = '2000-01-01 00:00:00'");
        $this->assertSame(410, $this->client()->get('/portal/activate/' . $m[1])->status);
        $this->assertSame(422, $this->client()->post('/portal/activate/' . $m[1], ['password' => self::PW, 'password_confirm' => self::PW])->status);
    }

    // ---- isolation entre parents ----

    public function testParentNeverReachesAnotherParentsChild(): void
    {
        $cl = $this->client()->loginAs($this->pA);
        $this->assertSame(200, $cl->get('/portal')->status);
        $this->assertSame(200, $cl->get("/portal/children/{$this->childA['uuid']}")->status);
        foreach (['', '/attendance', '/appointments', '/followups', '/reportcards', '/documents', '/invoices', '/requests', '/messages'] as $s) {
            $this->assertSame(404, $cl->get("/portal/children/{$this->childB['uuid']}$s")->status, "enfant d'un autre parent : $s");
        }
        $home = $cl->get('/portal')->body;
        $this->assertStringContainsString('PT-A1', $home);
        $this->assertStringNotContainsString('PT-B1', $home);
    }

    public function testEndedLinkRemovesAccessImmediately(): void
    {
        $this->assertSame(200, $this->client()->loginAs($this->pA)->get("/portal/children/{$this->childA['uuid']}")->status);
        $this->db->update('child_guardians', ['valid_to' => gmdate('Y-m-d H:i:s'), 'active_key' => null, 'end_reason' => 'test fictif'], ['id' => $this->linkA]);
        $this->assertSame(404, $this->client()->loginAs($this->pA)->get("/portal/children/{$this->childA['uuid']}")->status);
    }

    public function testStaffAndParentSurfacesAreSeparated(): void
    {
        $this->assertSame(403, $this->client()->loginAs($this->secA)->get('/portal')->status, 'le personnel n\'entre pas dans le portail');
        foreach (['/children', '/portal-admin/requests', '/portal-admin/messages', '/finance/invoices', '/admin/users'] as $p) {
            $this->assertSame(403, $this->client()->loginAs($this->pA)->get($p)->status, "parent sur $p");
        }
        $this->assertSame(302, $this->client()->loginAs($this->pA)->get('/')->status);
    }

    // ---- droits par responsable ----

    public function testRestrictedGuardianOnlySeesWhatTheirRightsAllow(): void
    {
        [$restricted, $link] = $this->makeParent('limite@pt.local', $this->childA, false, false);
        $cl = $this->client()->loginAs($restricted);
        $this->assertSame(200, $cl->get("/portal/children/{$this->childA['uuid']}/attendance")->status);
        foreach (['/followups', '/documents', '/reportcards', '/invoices'] as $s) {
            $this->assertSame(403, $cl->get("/portal/children/{$this->childA['uuid']}$s")->status, $s);
        }
        $r = $cl->post("/portal/children/{$this->childA['uuid']}/requests", ['kind' => 'ATTESTATION', 'subject' => 'Attestation', 'message' => 'Merci']);
        $this->assertSame(403, $r->status, 'demande administrative refusée sans droit');
        // droit retiré après coup => effet immédiat, historisé
        $this->setPerm($link, 'portal.attendance.view', false);
        $this->assertSame(403, $cl->get("/portal/children/{$this->childA['uuid']}/attendance")->status);
        $this->assertGreaterThanOrEqual(2, (int) $this->db->value("SELECT COUNT(*) FROM guardian_permissions WHERE child_guardian_id = ? AND permission_code = 'portal.attendance.view'", [$link]));
    }

    // ---- contenu non partagé ----

    public function testOnlyExplicitlySharedValidatedNonMedicalFollowupsAreVisible(): void
    {
        $this->record($this->childA, 'PRIVATE', 'OBSERVATION', 'VALIDE', 'PRIVEE');
        $this->record($this->childA, 'TEAM', 'BILAN', 'VALIDE', 'EQUIPE');
        $this->record($this->childA, 'PARENT', 'OBSERVATION', 'BROUILLON', 'BROUILLON');
        $this->record($this->childA, 'TEAM', 'MEDICAL', 'VALIDE', 'MEDICAL');
        $this->record($this->childA, 'PARENT', 'OBSERVATION', 'VALIDE', 'PARTAGE');
        $this->record($this->childB, 'PARENT', 'OBSERVATION', 'VALIDE', 'AUTREENFANT');
        $body = $this->client()->loginAs($this->pA)->get("/portal/children/{$this->childA['uuid']}/followups")->body;
        $this->assertStringContainsString('TEXTE-PARTAGE', $body);
        foreach (['PRIVEE', 'EQUIPE', 'BROUILLON', 'MEDICAL', 'AUTREENFANT'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $body, $hidden);
        }
    }

    public function testReportCardsOnlyWhenPublishedAndAppointmentsHideInternalOnes(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $crypto = $this->client()->app->c->get(Crypto::class);
        $year = $this->db->one('SELECT id FROM school_years LIMIT 1');
        if ($year === null) {
            $yid = $this->db->insert('school_years', ['uuid' => Uuid::v4(), 'label' => '2026-2027', 'start_date' => '2026-09-01', 'end_date' => '2027-07-31', 'is_current' => 1, 'created_at' => $now, 'updated_at' => $now]);
        } else {
            $yid = (int) $year['id'];
        }
        $grp = $this->db->insert('classes_groups', ['uuid' => Uuid::v4(), 'antenne_id' => $this->antA['id'], 'school_year_id' => $yid, 'name' => 'Groupe fictif', 'kind' => 'CLASSE', 'created_at' => $now, 'updated_at' => $now]);
        foreach ([['T1', 'VALIDE', $now, 'PUBLIEE'], ['T2', 'VALIDE', null, 'NONPUBLIEE'], ['T3', 'BROUILLON', null, 'BROUILLON']] as [$period, $status, $pub, $text]) {
            $this->db->insert('report_cards', ['uuid' => Uuid::v4(), 'child_id' => $this->childA['id'], 'school_year_id' => $yid, 'class_group_id' => $grp, 'period' => $period, 'status' => $status,
                'appreciation_enc' => $crypto->encrypt($text, 'school'), 'validated_at' => $status === 'VALIDE' ? $now : null, 'validated_by' => $status === 'VALIDE' ? $this->secA['id'] : null,
                'published_at' => $pub, 'published_by' => $pub ? $this->secA['id'] : null, 'created_at' => $now, 'updated_at' => $now]);
        }
        $body = $this->client()->loginAs($this->pA)->get("/portal/children/{$this->childA['uuid']}/reportcards")->body;
        $this->assertStringContainsString('PUBLIEE', $body);
        $this->assertStringNotContainsString('NONPUBLIEE', $body);
        $this->assertStringNotContainsString('>BROUILLON<', $body);

        foreach (['BILAN', 'SYNTHESE_EQUIPE', 'ADMINISTRATIF'] as $k) {
            $this->db->insert('appointments', ['uuid' => Uuid::v4(), 'antenne_id' => $this->antA['id'], 'kind' => $k, 'starts_at' => '2030-01-01 09:00:00', 'ends_at' => '2030-01-01 10:00:00', 'status' => 'CONFIRME', 'child_id' => $this->childA['id'], 'organizer_id' => $this->secA['id'], 'created_at' => $now, 'updated_at' => $now]);
        }
        $b = $this->client()->loginAs($this->pA)->get("/portal/children/{$this->childA['uuid']}/appointments")->body;
        $this->assertStringContainsString('Bilan', $b);
        $this->assertStringNotContainsString("Synthèse", $b);
        $this->assertStringNotContainsString('Administratif', $b);
    }

    // ---- téléchargement par lien signé ----

    private function sharedDoc(bool $shared): string
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\nPORTAL-DOC-FICTIF";
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, $pdf);
        $r = $this->client()->loginAs($this->secA)->post("/children/{$this->childA['uuid']}/documents", ['category' => 'CERTIFICAT', 'title' => 'Doc'],
            files: ['file' => ['name' => 'doc.pdf', 'tmp_name' => $tmp, 'size' => strlen($pdf), 'error' => UPLOAD_ERR_OK]]);
        @unlink($tmp);
        $this->assertSame(302, $r->status);
        $uuid = (string) $this->db->value('SELECT uuid FROM documents ORDER BY id DESC LIMIT 1');
        $this->db->execute('UPDATE documents SET visibility = ? WHERE uuid = ?', [$shared ? 'GUARDIAN_SHARED' : 'INSTITUTION', $uuid]);
        return $uuid;
    }

    public function testSignedDownloadOnlyForSharedDocumentAndBoundToUser(): void
    {
        $shared = $this->sharedDoc(true);
        $internal = $this->sharedDoc(false);
        $cl = $this->client()->loginAs($this->pA);
        $this->assertStringContainsString($shared, $cl->get("/portal/children/{$this->childA['uuid']}/documents")->body);
        $this->assertStringNotContainsString($internal, $cl->get("/portal/children/{$this->childA['uuid']}/documents")->body);
        $this->assertSame(404, $cl->get("/portal/children/{$this->childA['uuid']}/documents/$internal")->status, 'document interne non partagé');

        $step = $cl->get("/portal/children/{$this->childA['uuid']}/documents/$shared");
        $this->assertSame(302, $step->status);
        $signed = (string) $step->headers['Location'];
        $this->assertMatchesRegularExpression('#^/portal/dl/[0-9a-f-]{36}\?e=\d+&s=[0-9a-f]{64}$#', $signed);
        $dl = $cl->get(strtok($signed, '?'), ['e' => $this->q($signed, 'e'), 's' => $this->q($signed, 's')]);
        $this->assertSame(200, $dl->status);
        $this->assertStringContainsString('PORTAL-DOC-FICTIF', $dl->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE user_id = ? AND resource LIKE 'document.%'", [$this->pA['id']]));

        // signature falsifiée / expirée / d'un autre utilisateur
        $this->assertSame(403, $cl->get(strtok($signed, '?'), ['e' => $this->q($signed, 'e'), 's' => str_repeat('0', 64)])->status);
        $this->assertSame(403, $cl->get(strtok($signed, '?'), ['e' => time() - 10, 's' => $this->q($signed, 's')])->status);
        $this->assertSame(403, $this->client()->loginAs($this->pB)->get(strtok($signed, '?'), ['e' => $this->q($signed, 'e'), 's' => $this->q($signed, 's')])->status, 'lien non transférable');
        // signature valide mais document non partagé => 404 (la signature ne remplace pas le droit)
        $svc = $this->client()->app->c->get(PortalService::class);
        $p = $svc->signedDocumentPath((int) $this->pA['id'], $internal);
        $this->assertSame(404, $cl->get(strtok($p, '?'), ['e' => $this->q($p, 'e'), 's' => $this->q($p, 's')])->status);
        // droit retiré => refus même avec signature valide
        $this->setPerm($this->linkA, 'portal.documents.view', false);
        $this->assertSame(403, $cl->get(strtok($signed, '?'), ['e' => $this->q($signed, 'e'), 's' => $this->q($signed, 's')])->status);
    }

    private function q(string $url, string $k): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $o);
        return (string) $o[$k];
    }

    // ---- messagerie ----

    public function testMessagingIsEncryptedScopedAndNotifiesGuardian(): void
    {
        $cl = $this->client()->loginAs($this->pA);
        $r = $cl->post("/portal/children/{$this->childA['uuid']}/messages", ['service' => 'SECRETARIAT', 'subject' => 'Question', 'body' => 'MESSAGE-SECRET-FICTIF']);
        $this->assertSame(302, $r->status);
        $thread = basename((string) $r->headers['Location']);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM messages WHERE body_enc LIKE '%MESSAGE-SECRET%'"), 'chiffré en base');
        $this->assertStringContainsString('MESSAGE-SECRET-FICTIF', $cl->get("/portal/children/{$this->childA['uuid']}/messages/$thread")->body);
        // un autre parent n'ouvre pas ce fil
        $this->assertSame(404, $this->client()->loginAs($this->pB)->get("/portal/children/{$this->childB['uuid']}/messages/$thread")->status);
        $this->assertSame(404, $this->client()->loginAs($this->pB)->get("/portal/children/{$this->childA['uuid']}/messages/$thread")->status);
        // personnel d'une autre antenne : 404 ; de la bonne : OK
        $this->assertSame(404, $this->client()->loginAs($this->secB)->get("/portal-admin/messages/$thread")->status);
        $this->assertSame(200, $this->client()->loginAs($this->secA)->get("/portal-admin/messages/$thread")->status);
        $this->assertSame(302, $this->client()->loginAs($this->secA)->post("/portal-admin/messages/$thread/reply", ['body' => 'Réponse fictive'])->status);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->pA['id']]));
        $this->assertStringContainsString('Réponse fictive', $cl->get("/portal/children/{$this->childA['uuid']}/messages/$thread")->body);
        // sans droit messagerie : 403
        $this->setPerm($this->linkA, 'portal.messages.use', false);
        $this->assertSame(403, $cl->get("/portal/children/{$this->childA['uuid']}/messages/$thread")->status);
    }

    // ---- demandes ----

    public function testParentCanPreregisterAnotherChildWithoutCreatingARecord(): void
    {
        $cl = $this->client()->loginAs($this->pA);
        $url = "/portal/children/{$this->childA['uuid']}/requests";
        $children = (int) $this->db->value('SELECT COUNT(*) FROM children');
        $in = ['kind' => 'FRATRIE', 'child_first_name' => 'Fictive', 'child_last_name' => 'Delta', 'child_birth_date' => '2019-04-02', 'child_need' => 'Langage'];
        $this->assertStringContainsString('Préinscrire un autre enfant', $cl->get($url)->body);
        $this->assertSame(422, $cl->post($url, ['child_birth_date' => '2999-01-01'] + $in)->status);
        $this->assertSame(302, $cl->post($url, $in)->status);
        $this->assertSame(422, $cl->post($url, $in)->status, 'pas de doublon en cours');
        $this->assertSame('Préinscription : DELTA Fictive', $this->db->value("SELECT subject FROM portal_requests WHERE kind = 'FRATRIE'"));
        $this->assertSame($children, (int) $this->db->value('SELECT COUNT(*) FROM children'), 'aucun dossier créé');
        $uuid = (string) $this->db->value("SELECT uuid FROM portal_requests WHERE kind = 'FRATRIE'");
        $this->assertStringContainsString('Lier un responsable existant', $this->client()->loginAs($this->secA)->get("/portal-admin/requests/$uuid")->body);
    }

    public function testRequestsFlowRequiresMotivatedClosureAndIsScoped(): void
    {
        $cl = $this->client()->loginAs($this->pA);
        $r = $cl->post("/portal/children/{$this->childA['uuid']}/requests", ['kind' => 'ATTESTATION', 'subject' => 'Attestation de scolarité', 'message' => 'DEMANDE-FICTIVE']);
        $this->assertSame(302, $r->status);
        $uuid = (string) $this->db->value('SELECT uuid FROM portal_requests');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM portal_requests WHERE message_enc LIKE '%DEMANDE-FICTIVE%'"));
        $this->assertSame(404, $this->client()->loginAs($this->secB)->get("/portal-admin/requests/$uuid")->status);
        $this->assertStringContainsString('DEMANDE-FICTIVE', $this->client()->loginAs($this->secA)->get("/portal-admin/requests/$uuid")->body);
        $no = $this->client()->loginAs($this->secA)->post("/portal-admin/requests/$uuid", ['status' => 'TRAITEE', 'response' => '']);
        $this->assertSame(422, $no->status);
        $ok = $this->client()->loginAs($this->secA)->post("/portal-admin/requests/$uuid", ['status' => 'TRAITEE', 'response' => 'Disponible au secrétariat.']);
        $this->assertSame(302, $ok->status);
        $this->assertStringContainsString('Disponible au secrétariat.', $cl->get("/portal/children/{$this->childA['uuid']}/requests")->body);
        $this->assertSame(422, $this->client()->loginAs($this->secA)->post("/portal-admin/requests/$uuid", ['status' => 'EN_COURS', 'response' => ''])->status, 'demande close non modifiable');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'portal.request_handled'"));
        // l'autre parent ne voit pas la demande
        $this->assertStringNotContainsString('Attestation de scolarité', $this->client()->loginAs($this->pB)->get("/portal/children/{$this->childB['uuid']}/requests")->body);
    }

    // ---- notifications ----

    public function testNotificationsQueueGenericContentAndRetry(): void
    {
        $n = $this->client()->app->c->get(NotificationService::class);
        $this->setPerm($this->linkB, 'portal.notifications.receive', false);
        $this->assertSame(1, $n->notifyGuardiansOfChild((int) $this->childA['id'], 'Nouveau suivi partagé', 'Détail dans le portail.', '/portal'));
        $this->assertSame(0, $n->notifyGuardiansOfChild((int) $this->childB['id'], 'X', 'Y', '/portal'), 'droit « notifications » retiré');
        $this->assertSame(1, $n->unreadCount((int) $this->pA['id']));
        $res = $n->processQueue();
        $this->assertSame(1, $res['sent']);
        $this->assertCount(1, $this->mailer->sent);
        $this->assertStringNotContainsString('FICTIF', $this->mailer->sent[0]['body'], 'aucun nom d\'enfant dans l\'e-mail');
        $this->assertSame(0, $n->processQueue()['sent'], 'envoi unique');
        $n->markAllRead((int) $this->pA['id']);
        $this->assertSame(0, $n->unreadCount((int) $this->pA['id']));
    }

    public function testNotificationFailureIsRetriedThenMarkedFailed(): void
    {
        $failing = new class implements \App\Services\Mailer {
            public function send(string $to, string $subject, string $body): void { throw new \RuntimeException('SMTP indisponible'); }
        };
        $n = new NotificationService($this->db, $failing, 'http://x.test');
        $n->notifyUser((int) $this->pA['id'], 'Test', 'Corps', '/portal');
        for ($i = 0; $i < NotificationService::MAX_ATTEMPTS; $i++) {
            $this->db->execute("UPDATE notifications SET next_attempt_at = '2000-01-01 00:00:00' WHERE channel = 'EMAIL' AND status = 'PENDING'");
            $n->processQueue();
        }
        $row = $this->db->one("SELECT status, attempts, error FROM notifications WHERE channel = 'EMAIL'");
        $this->assertSame('FAILED', $row['status']);
        $this->assertSame(NotificationService::MAX_ATTEMPTS, (int) $row['attempts']);
    }

    // ---- factures ----

    public function testInvoicesOnlyForFinancialGuardianAndOwnPayer(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $acc = (int) $this->db->value("SELECT id FROM accounts WHERE code = '7062'");
        $svc = $this->db->insert('service_catalog', ['uuid' => Uuid::v4(), 'code' => 'PT-SVC', 'label' => 'Mensualité fictive', 'category' => 'MENSUALITE', 'revenue_account_id' => $acc, 'created_at' => $now]);
        $gA = (int) $this->db->value('SELECT id FROM guardians WHERE user_id = ?', [$this->pA['id']]);
        $payer = $this->db->insert('payers', ['uuid' => Uuid::v4(), 'antenne_id' => $this->antA['id'], 'type' => 'FAMILLE', 'name' => 'Payeur fictif', 'guardian_id' => $gA, 'created_at' => $now]);
        $inv = $this->db->insert('invoices', ['uuid' => Uuid::v4(), 'kind' => 'FACTURE', 'number' => 'FA-PT-0001', 'status' => 'EMISE', 'antenne_id' => $this->antA['id'], 'payer_id' => $payer, 'issue_date' => '2026-10-01', 'due_date' => '2026-10-31', 'total' => 50000, 'created_by' => $this->secA['id'], 'issued_by' => $this->secA['id'], 'issued_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $this->db->insert('invoice_lines', ['invoice_id' => $inv, 'line_no' => 1, 'child_id' => $this->childA['id'], 'service_id' => $svc, 'description' => 'Mensualité', 'qty' => 1, 'unit_price' => 50000, 'line_total' => 50000]);
        $this->assertStringContainsString('FA-PT-0001', $this->client()->loginAs($this->pA)->get("/portal/children/{$this->childA['uuid']}/invoices")->body);
        // un co-responsable non financier ne voit rien (droit absent) ; et un financier d'un autre payeur ne voit pas cette facture
        [$other] = $this->makeParent('coparent@pt.local', $this->childA, true, false);
        $this->assertSame(403, $this->client()->loginAs($other)->get("/portal/children/{$this->childA['uuid']}/invoices")->status);
        [$otherFin] = $this->makeParent('financier2@pt.local', $this->childA, true, true);
        $this->assertStringNotContainsString('FA-PT-0001', $this->client()->loginAs($otherFin)->get("/portal/children/{$this->childA['uuid']}/invoices")->body);
    }

    // ---- sécurité HTTP ----

    public function testPortalPostsRequireCsrfAndPagesCarryNoInlineStyle(): void
    {
        $cl = $this->client()->loginAs($this->pA);
        $this->assertSame(419, $cl->post("/portal/children/{$this->childA['uuid']}/requests", ['kind' => 'ATTESTATION', 'subject' => 'abc', 'message' => 'x'], false)->status);
        foreach (['', '/requests', '/messages', '/attendance'] as $s) {
            $b = $cl->get("/portal/children/{$this->childA['uuid']}$s")->body;
            $this->assertDoesNotMatchRegularExpression('/\sstyle=|\sonclick=|<script(?![^>]*src=)/i', $b, $s);
        }
    }

    public function testEscapingOfParentSuppliedText(): void
    {
        $cl = $this->client()->loginAs($this->pA);
        $cl->post("/portal/children/{$this->childA['uuid']}/requests", ['kind' => 'ABSENCE', 'subject' => '<script>alert(1)</script>', 'message' => '<img src=x onerror=alert(1)>']);
        $uuid = (string) $this->db->value('SELECT uuid FROM portal_requests');
        $b = $this->client()->loginAs($this->secA)->get("/portal-admin/requests/$uuid")->body;
        $this->assertStringNotContainsString('<script>alert(1)', $b);
        $this->assertStringNotContainsString('<img src=x', $b);
    }
}
