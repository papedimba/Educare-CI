<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use Tests\TestCase;

/** Phase 3 : équipe de suivi, dossier clinique chiffré, visibilité, bris de glace, PPA, séances, présences. Données fictives. */
final class CareTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $ortho;
    private array $ortho2;
    private array $psy;
    private array $edu;
    private array $teacher;
    private array $nurse;
    private array $dirA;
    private array $dirB;
    private array $dg;
    private array $sec;
    private array $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('CA_A');
        $this->b = $this->makeAntenne('CA_B');
        $this->ortho = $this->makeUser('ortho@ca.local', ['orthophoniste'], ['CA_A'], self::MFA);
        $this->ortho2 = $this->makeUser('ortho2@ca.local', ['orthophoniste'], ['CA_A'], self::MFA);
        $this->psy = $this->makeUser('psy@ca.local', ['psychologue'], ['CA_A'], self::MFA);
        $this->edu = $this->makeUser('edu@ca.local', ['educateur_specialise'], ['CA_A'], self::MFA);
        $this->teacher = $this->makeUser('ens@ca.local', ['enseignant'], ['CA_A'], self::MFA);
        $this->nurse = $this->makeUser('inf@ca.local', ['infirmier'], ['CA_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@ca.local', ['directeur_antenne'], ['CA_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@ca.local', ['directeur_antenne'], ['CA_B'], self::MFA);
        $this->dg = $this->makeUser('dg@ca.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->sec = $this->makeUser('sec@ca.local', ['secretaire'], ['CA_A']);
        $this->child = $this->makeChild($this->a, 'Alpha');
        foreach ([[$this->ortho, 'ORTHOPHONISTE'], [$this->psy, 'PSYCHOLOGUE'], [$this->edu, 'EDUCATEUR'], [$this->teacher, 'ENSEIGNANT'], [$this->nurse, 'INFIRMIER']] as [$u, $r]) {
            $this->team($this->child, $u, $r);
        }
    }

    /** @return array<string,mixed> */
    private function makeChild(array $antenne, string $last, string $status = 'INSCRIT'): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', [
            'uuid' => Uuid::v4(), 'matricule' => 'EC-TST-' . substr(bin2hex(random_bytes(4)), 0, 5), 'last_name' => strtoupper($last), 'first_name' => 'Fictif',
            'birth_date' => '2017-03-03', 'sex' => 'F', 'status' => $status, 'current_antenne_id' => $antenne['id'], 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    private function team(array $child, array $user, string $role): void
    {
        $this->db->insert('child_care_team', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'user_id' => $user['id'], 'role_in_care' => $role, 'valid_from' => '2000-01-01 00:00:00', 'active_key' => 1, 'added_by' => $user['id']]);
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function rec(array $author, string $kind = 'OBSERVATION', array $extra = [], ?array $child = null): string
    {
        $child ??= $this->child;
        $r = $this->as($author)->post('/care/children/' . $child['uuid'] . '/records', $extra + [
            'kind' => $kind, 'title' => 'Titre fictif', 'text' => 'SECRET-CLINIQUE-FICTIF', 'visibility' => 'TEAM', 'validate_now' => $kind === 'SEANCE' ? '' : '1', // un compte rendu de séance passe par la relecture
            'antecedent' => 'a', 'behavior' => 'b', 'consequence' => 'c',
        ]);
        $this->assertSame(302, $r->status, $r->body);
        return (string) $this->db->value('SELECT uuid FROM clinical_records ORDER BY id DESC LIMIT 1');
    }

    private function url(string $suffix = '', ?array $child = null): string
    {
        return '/care/children/' . ($child ?? $this->child)['uuid'] . $suffix;
    }

    // ---------- accès ----------

    public function testTeamMemberSeesDossierOthersGet404(): void
    {
        $this->assertSame(200, $this->as($this->ortho)->get($this->url())->status);
        $r = $this->as($this->ortho2)->get($this->url());
        $this->assertSame(403, $r->status, 'même antenne, hors équipe : formulaire d\'accès exceptionnel seulement');
        $this->assertStringNotContainsString('ALPHA', $r->body);
        $other = $this->makeUser('ortho.b@ca.local', ['orthophoniste'], ['CA_B'], self::MFA);
        $this->assertSame(404, $this->as($other)->get($this->url())->status, 'autre antenne');
        $this->assertSame(403, $this->as($this->sec)->get($this->url())->status, 'secrétaire : aucune permission clinique');
        $this->assertSame(403, $this->as($this->sec)->get('/care/children')->status);
    }

    public function testListOfMyChildrenIsLimitedToTeam(): void
    {
        $other = $this->makeChild($this->a, 'Beta');
        $body = $this->as($this->ortho)->get('/care/children')->body;
        $this->assertStringContainsString('ALPHA', $body);
        $this->assertStringNotContainsString('BETA', $body);
    }

    public function testSupervisionIsReadOnlyScopedAndLogged(): void
    {
        $rec = $this->rec($this->ortho, 'EVALUATION');
        $r = $this->as($this->dirA)->get($this->url("/records/$rec"));
        $this->assertSame(200, $r->status);
        $this->assertGreaterThanOrEqual(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE user_id = ? AND resource LIKE 'clinical.record.%'", [$this->dirA['id']]));
        $this->assertSame(403, $this->as($this->dirA)->post($this->url('/records'), ['kind' => 'OBSERVATION', 'title' => 'x', 'text' => 'y'])->status, 'supervision = lecture seule');
        $this->assertSame(404, $this->as($this->dirB)->get($this->url("/records/$rec"))->status, 'autre antenne');
        $this->assertSame(200, $this->as($this->dg)->get($this->url("/records/$rec"))->status);
    }

    public function testTeamManagementValidatesEligibility(): void
    {
        $c = $this->as($this->dirA);
        $c->post($this->url('/team'), ['user' => $this->ortho2['uuid'], 'role' => 'ORTHOPHONISTE']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM child_care_team WHERE child_id = ? AND user_id = ? AND valid_to IS NULL', [$this->child['id'], $this->ortho2['id']]));
        $this->assertSame(200, $this->as($this->ortho2)->get($this->url())->status);
        // hors périmètre / sans permission clinique : refusé
        $foreign = $this->makeUser('ortho.b2@ca.local', ['orthophoniste'], ['CA_B'], self::MFA);
        $c->post($this->url('/team'), ['user' => $foreign['uuid'], 'role' => 'ORTHOPHONISTE']);
        $c->post($this->url('/team'), ['user' => $this->sec['uuid'], 'role' => 'REFERENT']);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM child_care_team WHERE user_id IN (?, ?)', [$foreign['id'], $this->sec['id']]));
        // clôture : historique conservé, accès retiré immédiatement
        $m = $this->db->value('SELECT uuid FROM child_care_team WHERE child_id = ? AND user_id = ?', [$this->child['id'], $this->ortho2['id']]);
        $c->post($this->url("/team/$m/end"), ['reason' => 'Réaffectation']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM child_care_team WHERE uuid = ?', [$m]));
        $this->assertSame(403, $this->as($this->ortho2)->get($this->url())->status);
        // un thérapeute ne gère pas les équipes
        $this->assertSame(403, $this->as($this->ortho)->post($this->url('/team'), ['user' => $this->ortho2['uuid'], 'role' => 'ORTHOPHONISTE'])->status);
    }

    // ---------- contenu, chiffrement, visibilité ----------

    public function testContentEncryptedAtRestAndRoundTrip(): void
    {
        $rec = $this->rec($this->ortho);
        $raw = (string) $this->db->value('SELECT content_enc FROM clinical_records WHERE uuid = ?', [$rec]);
        $this->assertStringStartsWith('v1:', $raw);
        $this->assertStringNotContainsString('SECRET-CLINIQUE-FICTIF', $raw);
        $this->assertStringNotContainsString('Titre fictif', $raw);
        $this->assertStringContainsString('SECRET-CLINIQUE-FICTIF', $this->as($this->psy)->get($this->url("/records/$rec"))->body);
        // l'audit ne contient jamais le contenu
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE after_json LIKE '%SECRET-CLINIQUE%'"));
    }

    public function testPrivateNoteIsAuthorOnlyEvenForDirection(): void
    {
        $rec = $this->rec($this->psy, 'OBSERVATION', ['visibility' => 'PRIVATE']);
        $this->assertSame(200, $this->as($this->psy)->get($this->url("/records/$rec"))->status);
        foreach ([$this->ortho, $this->edu, $this->dirA, $this->dg] as $u) {
            $this->assertSame(404, $this->as($u)->get($this->url("/records/$rec"))->status, $u['email']);
            $this->assertStringNotContainsString('Titre fictif', $this->as($u)->get($this->url())->body);
        }
    }

    public function testDraftVisibleOnlyToAuthorThenImmutableAfterValidation(): void
    {
        $rec = $this->rec($this->ortho, 'OBSERVATION', ['validate_now' => '']);
        $this->assertSame(404, $this->as($this->psy)->get($this->url("/records/$rec"))->status, 'brouillon d\'un autre');
        $this->assertSame(200, $this->as($this->ortho)->get($this->url("/records/$rec"))->status);
        $this->as($this->ortho)->post($this->url("/records/$rec"), ['title' => 'Modifié', 'text' => 'nouveau', 'visibility' => 'TEAM']);
        $this->as($this->ortho)->post($this->url("/records/$rec/validate"));
        $this->assertSame('VALIDE', $this->db->value('SELECT status FROM clinical_records WHERE uuid = ?', [$rec]));
        $before = $this->db->value('SELECT content_enc FROM clinical_records WHERE uuid = ?', [$rec]);
        $this->as($this->ortho)->post($this->url("/records/$rec"), ['title' => 'Falsifié', 'text' => 'x', 'visibility' => 'TEAM']);
        $this->assertSame($before, $this->db->value('SELECT content_enc FROM clinical_records WHERE uuid = ?', [$rec]), 'contenu validé inchangé');
        $this->as($this->ortho)->post($this->url("/records/$rec/delete"));
        $this->assertNull($this->db->value('SELECT deleted_at FROM clinical_records WHERE uuid = ?', [$rec]), 'un écrit validé ne se supprime pas');
        // addendum : auteur seulement
        $this->as($this->psy)->post($this->url("/records/$rec/addendum"), ['text' => 'Intrusion addendum']);
        $this->as($this->ortho)->post($this->url("/records/$rec/addendum"), ['text' => 'Précision ultérieure']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM clinical_record_addenda a JOIN clinical_records r ON r.id = a.record_id WHERE r.uuid = ?', [$rec]));
        $this->assertStringContainsString('Précision ultérieure', $this->as($this->psy)->get($this->url("/records/$rec"))->body);
    }

    public function testKindPermissions(): void
    {
        $eval = $this->rec($this->ortho, 'EVALUATION');
        $this->assertSame(404, $this->as($this->teacher)->get($this->url("/records/$eval"))->status, 'enseignant : pas d\'évaluation');
        $this->assertStringNotContainsString('Titre fictif', $this->as($this->teacher)->get($this->url())->body);
        $this->assertSame(403, $this->as($this->teacher)->post($this->url('/records'), ['kind' => 'EVALUATION', 'title' => 'x', 'text' => 'y'])->status);
        $abc = $this->rec($this->teacher, 'ABC');
        $this->assertSame(200, $this->as($this->ortho)->get($this->url("/records/$abc"))->status);
        $this->assertSame(403, $this->as($this->ortho)->post($this->url('/records'), ['kind' => 'MEDICAL', 'title' => 'x', 'text' => 'y'])->status);
    }

    public function testParentSharingIsExplicitLoggedAndAuthorOnly(): void
    {
        $rec = $this->rec($this->psy, 'OBSERVATION');
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$rec]), 'jamais partagé par défaut');
        $this->as($this->ortho)->post($this->url("/records/$rec/share"), ['share' => '1', 'reason' => 'Souhait des parents']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$rec]), 'non-auteur : refusé');
        $this->as($this->psy)->post($this->url("/records/$rec/share"), ['share' => '1', 'reason' => '']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$rec]), 'motif obligatoire');
        $this->as($this->psy)->post($this->url("/records/$rec/share"), ['share' => '1', 'reason' => 'Restitution aux parents']);
        $this->assertSame('PARENT', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$rec]));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM clinical_visibility_log l JOIN clinical_records r ON r.id = l.record_id WHERE r.uuid = ? AND l.to_visibility = ?', [$rec, 'PARENT']));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'clinical.shared_parent' AND entity_id = ?", [$rec]));
        $this->as($this->psy)->post($this->url("/records/$rec/share"), ['share' => '0', 'reason' => 'Retrait demandé']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$rec]));
        // brouillon : non partageable
        $draft = $this->rec($this->psy, 'OBSERVATION', ['validate_now' => '']);
        $this->as($this->psy)->post($this->url("/records/$draft/share"), ['share' => '1', 'reason' => 'Test brouillon']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$draft]));
    }

    public function testMedicalNeverSharableToParents(): void
    {
        $rec = $this->rec($this->nurse, 'MEDICAL');
        $this->as($this->nurse)->post($this->url("/records/$rec/share"), ['share' => '1', 'reason' => 'Tentative de partage']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM clinical_records WHERE uuid = ?', [$rec]));
        $this->expectException(\PDOException::class); // garde-fou en base (contrainte CHECK)
        $this->db->execute("UPDATE clinical_records SET visibility = 'PARENT' WHERE uuid = ?", [$rec]);
    }

    public function testMedicalAccessFlow(): void
    {
        $this->rec($this->nurse, 'MEDICAL');
        $this->assertStringNotContainsString('SECRET-CLINIQUE', $this->as($this->nurse)->get($this->url())->body, 'jamais dans la liste générale');
        $this->assertStringNotContainsString('SECRET-CLINIQUE', $this->as($this->psy)->get($this->url())->body);
        $r = $this->as($this->nurse)->post($this->url('/medical'), ['purpose' => '']);
        $this->assertSame(302, $r->status);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource LIKE 'clinical.medical.list.%'"));
        $ok = $this->as($this->nurse)->post($this->url('/medical'), ['purpose' => 'Préparation de la collation']);
        $this->assertStringContainsString('SECRET-CLINIQUE-FICTIF', $ok->body);
        $this->assertSame('Préparation de la collation', $this->db->value("SELECT purpose FROM access_logs WHERE resource LIKE 'clinical.medical.list.%' ORDER BY id DESC LIMIT 1"));
        $this->assertSame(403, $this->as($this->ortho)->post($this->url('/medical'), ['purpose' => 'Curiosité mal placée'])->status, 'sans permission médicale');
        $this->assertSame(200, $this->as($this->dg)->post($this->url('/medical'), ['purpose' => 'Contrôle de direction'])->status);
        $nurseB = $this->makeUser('inf.b@ca.local', ['infirmier'], ['CA_B'], self::MFA);
        $this->assertSame(404, $this->as($nurseB)->post($this->url('/medical'), ['purpose' => 'Hors périmètre'])->status);
        $this->assertSame(403, $this->as($this->dirB)->post($this->url('/medical'), ['purpose' => 'Sans permission'])->status);
    }

    // ---------- bris de glace ----------

    public function testBreakGlassFlow(): void
    {
        $stranger = $this->makeUser('psy2@ca.local', ['psychologue'], ['CA_A'], self::MFA);
        $r = $this->as($stranger)->get($this->url());
        $this->assertSame(403, $r->status);
        $this->assertStringContainsString('accès exceptionnel', mb_strtolower($r->body));
        $this->assertStringNotContainsString('ALPHA', $r->body, 'seul le matricule est révélé');
        $this->as($stranger)->post($this->url('/breakglass'), ['reason' => 'court']);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM break_glass_grants'));
        $this->as($stranger)->post($this->url('/breakglass'), ['reason' => 'Crise convulsive en cours, dossier requis']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM break_glass_grants'));
        $this->assertSame(200, $this->as($stranger)->get($this->url())->status);
        $this->assertSame(403, $this->as($stranger)->post($this->url('/records'), ['kind' => 'OBSERVATION', 'title' => 'x', 'text' => 'y'])->status, 'lecture seule');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'breakglass.granted'"));
        $g = $this->db->one('SELECT * FROM break_glass_grants');
        $this->assertSame(403, $this->as($stranger)->post('/care/breakglass/' . $g['uuid'] . '/review')->status);
        $this->as($this->dirA)->post('/care/breakglass/' . $g['uuid'] . '/review');
        $this->assertNotNull($this->db->value('SELECT reviewed_at FROM break_glass_grants WHERE id = ?', [$g['id']]));
        // expiration
        $this->db->execute('UPDATE break_glass_grants SET expires_at = ?', [gmdate('Y-m-d H:i:s', time() - 5)]);
        $this->assertSame(403, $this->as($stranger)->get($this->url())->status);
        // un enseignant (sans permission d'accès exceptionnel) n'a rien à demander
        $t2 = $this->makeUser('ens2@ca.local', ['enseignant'], ['CA_A'], self::MFA);
        $this->assertSame(404, $this->as($t2)->get($this->url())->status);
    }

    // ---------- PPA ----------

    public function testPpaVersioningAndPermissions(): void
    {
        $c = $this->as($this->psy);
        $c->post($this->url('/ppa'), ['start_date' => '2026-01-01', 'review_date' => '2026-06-30', 'summary' => 'Synthèse SECRET-PPA']);
        $p1 = $this->db->one('SELECT * FROM ppa ORDER BY id DESC LIMIT 1');
        $this->assertSame('BROUILLON', $p1['status']);
        $this->assertStringNotContainsString('SECRET-PPA', (string) $p1['summary_enc']);
        $c->post($this->url('/ppa'), ['start_date' => '2026-01-01', 'review_date' => '2026-06-30']); // second brouillon refusé
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM ppa'));
        $c->post($this->url('/ppa/' . $p1['uuid'] . '/activate')); // sans objectif
        $this->assertSame('BROUILLON', $this->db->value('SELECT status FROM ppa WHERE id = ?', [$p1['id']]));
        $c->post($this->url('/ppa/' . $p1['uuid'] . '/objectives'), ['domain' => 'COMMUNICATION', 'description' => 'Demander avec un pictogramme SECRET-OBJ', 'parent_visible_text' => 'Apprendre à demander']);
        $this->assertStringNotContainsString('SECRET-OBJ', (string) $this->db->value('SELECT description_enc FROM ppa_objectives LIMIT 1'));
        $this->assertSame(403, $this->as($this->edu)->post($this->url('/ppa/' . $p1['uuid'] . '/activate'))->status, 'validation : permission dédiée');
        $c->post($this->url('/ppa/' . $p1['uuid'] . '/activate'));
        $this->assertSame('ACTIF', $this->db->value('SELECT status FROM ppa WHERE id = ?', [$p1['id']]));
        // objectif ajouté à une version active : refusé (nouvelle version requise)
        $c->post($this->url('/ppa/' . $p1['uuid'] . '/objectives'), ['domain' => 'AUTONOMIE', 'description' => 'Autre']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM ppa_objectives'));
        // suivi d'un objectif sans nouvelle version
        $o = $this->db->value('SELECT uuid FROM ppa_objectives LIMIT 1');
        $c->post($this->url('/ppa/' . $p1['uuid'] . "/objectives/$o/status"), ['status' => 'ATTEINT']);
        $this->assertSame('ATTEINT', $this->db->value('SELECT status FROM ppa_objectives WHERE uuid = ?', [$o]));
        // version 2 -> archive la 1
        $c->post($this->url('/ppa'), ['start_date' => '2026-07-01', 'review_date' => '2026-12-31']);
        $p2 = $this->db->one('SELECT * FROM ppa WHERE version = 2');
        $this->assertSame((int) $p1['id'], (int) $p2['supersedes_id']);
        $c->post($this->url('/ppa/' . $p2['uuid'] . '/objectives'), ['domain' => 'AUTONOMIE', 'description' => 'Se laver les mains']);
        $c->post($this->url('/ppa/' . $p2['uuid'] . '/activate'));
        $this->assertSame('ARCHIVE', $this->db->value('SELECT status FROM ppa WHERE id = ?', [$p1['id']]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM ppa WHERE child_id = ? AND status = 'ACTIF'", [$this->child['id']]));
        $this->assertSame(200, $this->as($this->dirA)->get($this->url('/ppa'))->status, 'supervision en lecture');
        $this->assertSame(403, $this->as($this->dirA)->post($this->url('/ppa'), ['start_date' => '2026-01-01', 'review_date' => '2026-02-01'])->status);
        $this->assertSame(404, $this->as($this->ortho2)->get($this->url('/ppa'))->status);
    }

    // ---------- séances ----------

    private function sessionData(array $extra = []): array
    {
        return $extra + ['antenne' => $this->a['uuid'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => '2026-03-02T09:00', 'ends_at' => '2026-03-02T09:45', 'children' => [$this->child['uuid']]];
    }

    private function room(array $antenne, string $name): array
    {
        $id = $this->db->insert('rooms', ['uuid' => Uuid::v4(), 'antenne_id' => $antenne['id'], 'name' => $name, 'is_active' => 1, 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);
        return $this->db->one('SELECT * FROM rooms WHERE id = ?', [$id]);
    }

    private function sessionCount(): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM therapy_sessions WHERE status <> 'ANNULEE'");
    }

    public function testSchedulingAndConflicts(): void
    {
        $room = $this->room($this->a, 'Salle 1');
        $c = $this->as($this->ortho);
        $r = $c->post('/care/sessions', $this->sessionData(['room' => $room['uuid']]));
        $this->assertSame(302, $r->status, $r->body);
        $this->assertSame(1, $this->sessionCount());
        // même professionnel, créneau chevauchant
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData(['starts_at' => '2026-03-02T09:30', 'ends_at' => '2026-03-02T10:00']))->status);
        // créneau adjacent : permis
        $this->assertSame(302, $c->post('/care/sessions', $this->sessionData(['starts_at' => '2026-03-02T09:45', 'ends_at' => '2026-03-02T10:30']))->status);
        // même enfant avec un autre professionnel (équipe commune), même heure
        $this->team($this->child, $this->ortho2, 'ORTHOPHONISTE');
        $r = $this->as($this->ortho2)->post('/care/sessions', $this->sessionData(['starts_at' => '2026-03-02T09:15', 'ends_at' => '2026-03-02T09:30']));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('enfants', $r->body);
        // même salle, autre enfant/professionnel
        $child2 = $this->makeChild($this->a, 'Gamma');
        $this->team($child2, $this->ortho2, 'ORTHOPHONISTE');
        $r = $this->as($this->ortho2)->post('/care/sessions', $this->sessionData(['room' => $room['uuid'], 'children' => [$child2['uuid']]]));
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('salle', mb_strtolower($r->body));
        // sans salle : permis (ressources distinctes)
        $this->assertSame(302, $this->as($this->ortho2)->post('/care/sessions', $this->sessionData(['children' => [$child2['uuid']]]))->status);
        $this->assertSame(3, $this->sessionCount());
    }

    public function testCancelledSessionFreesTheSlot(): void
    {
        $c = $this->as($this->ortho);
        $uuid = basename((string) $c->post('/care/sessions', $this->sessionData())->headers['Location']);
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData())->status);
        $c->post("/care/sessions/$uuid/cancel");
        $this->assertSame('ANNULEE', $this->db->value('SELECT status FROM therapy_sessions WHERE uuid = ?', [$uuid]));
        $this->assertSame(302, $c->post('/care/sessions', $this->sessionData())->status);
    }

    public function testSchedulingRules(): void
    {
        $c = $this->as($this->ortho);
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData(['ends_at' => '2026-03-02T08:00']))->status, 'fin avant début');
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData(['ends_at' => '2026-03-02T15:00']))->status, 'plus de 4 h');
        $other = $this->makeChild($this->a, 'Delta'); // pas dans l'équipe du thérapeute
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData(['children' => [$other['uuid']]]))->status);
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData(['children' => [$this->child['uuid'], $other['uuid']]]))->status, 'individuelle = 1 enfant');
        $this->assertSame(422, $c->post('/care/sessions', $this->sessionData(['antenne' => $this->b['uuid']]))->status, 'hors périmètre');
        $this->assertSame(403, $this->as($this->teacher)->post('/care/sessions', $this->sessionData())->status, 'enseignant : ne planifie pas');
        $this->assertSame(403, $c->post('/care/sessions', $this->sessionData(['therapist' => $this->ortho2['uuid']]))->status, 'pas pour un autre sans sessions.manage');
        $this->assertSame(0, $this->sessionCount());
        // la direction/secrétariat planifie pour un professionnel de l'équipe
        $this->assertSame(302, $this->as($this->sec)->post('/care/sessions', $this->sessionData(['therapist' => $this->ortho['uuid']]))->status);
    }

    public function testSessionVisibilityAndCompletion(): void
    {
        $c = $this->as($this->ortho);
        $uuid = basename((string) $c->post('/care/sessions', $this->sessionData(['starts_at' => '2026-03-02T09:00', 'ends_at' => '2026-03-02T09:30']))->headers['Location']);
        $this->assertSame(404, $this->as($this->dirB)->get("/care/sessions/$uuid")->status);
        $this->assertSame(200, $this->as($this->psy)->get("/care/sessions/$uuid")->status, 'membre de l\'équipe de l\'enfant');
        $cs = $this->as($this->psy)->get("/care/sessions/$uuid")->body;
        $this->assertStringContainsString('print-head', $cs);
        $this->assertStringContainsString('Document confidentiel', $cs);
        $this->assertSame(404, $this->as($this->ortho2)->get("/care/sessions/$uuid")->status);
        $this->assertSame(403, $this->as($this->psy)->post("/care/sessions/$uuid/complete", ['attendance' => [$this->child['uuid'] => 'PRESENT']])->status, 'sessions.schedule mais pas son séance');
        $c->post("/care/sessions/$uuid/complete", ['attendance' => []]);
        $this->assertSame('PLANIFIEE', $this->db->value('SELECT status FROM therapy_sessions WHERE uuid = ?', [$uuid]));
        $c->post("/care/sessions/$uuid/complete", ['attendance' => [$this->child['uuid'] => 'PRESENT']]);
        $this->assertSame('REALISEE', $this->db->value('SELECT status FROM therapy_sessions WHERE uuid = ?', [$uuid]));
        // compte rendu : réservé au thérapeute de la séance
        $form = $c->get($this->url('/records/new'), ['kind' => 'SEANCE', 'session' => $uuid]);
        $this->assertSame(200, $form->status);
        $this->rec($this->ortho, 'SEANCE', ['session' => $uuid]);
        $r = $this->as($this->psy)->post($this->url('/records'), ['kind' => 'SEANCE', 'title' => 'x', 'text' => 'y', 'session' => $uuid]);
        $this->assertSame(422, $r->status);
        // une séance future ne se clôture pas
        $future = basename((string) $c->post('/care/sessions', $this->sessionData(['starts_at' => '2099-03-02T09:00', 'ends_at' => '2099-03-02T09:30']))->headers['Location']);
        $c->post("/care/sessions/$future/complete", ['attendance' => [$this->child['uuid'] => 'PRESENT']]);
        $this->assertSame('PLANIFIEE', $this->db->value('SELECT status FROM therapy_sessions WHERE uuid = ?', [$future]));
    }

    // ---------- présences ----------

    private function classWithChild(): array
    {
        $now = '2000-01-01 00:00:00';
        $yid = $this->db->insert('school_years', ['uuid' => Uuid::v4(), 'label' => '2098-2099', 'start_date' => '2098-09-01', 'end_date' => '2099-07-31', 'is_current' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $gid = $this->db->insert('classes_groups', ['uuid' => Uuid::v4(), 'antenne_id' => $this->a['id'], 'school_year_id' => $yid, 'name' => 'Groupe T', 'kind' => 'GROUPE', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->db->insert('enrollments', ['uuid' => Uuid::v4(), 'child_id' => $this->child['id'], 'school_year_id' => $yid, 'antenne_id' => $this->a['id'], 'class_group_id' => $gid, 'kind' => 'INSCRIPTION', 'status' => 'ACTIVE', 'active_key' => 1, 'start_date' => '2000-01-01', 'created_at' => $now]);
        return $this->db->one('SELECT * FROM classes_groups WHERE id = ?', [$gid]);
    }

    public function testAttendanceScopedToAssignedGroup(): void
    {
        $g = $this->classWithChild();
        $day = gmdate('Y-m-d');
        $body = $this->as($this->teacher)->get('/school/attendance', ['group' => $g['uuid'], 'date' => $day])->body;
        $this->assertStringNotContainsString('ALPHA', $body, 'classe non assignée : rien');
        $this->db->insert('class_group_staff', ['class_group_id' => $g['id'], 'user_id' => $this->teacher['id']]);
        $body = $this->as($this->teacher)->get('/school/attendance', ['group' => $g['uuid'], 'date' => $day])->body;
        $this->assertStringContainsString('ALPHA', $body);
        $this->as($this->teacher)->post('/school/attendance', ['group' => $g['uuid'], 'date' => $day, 'status' => [$this->child['uuid'] => 'RETARD'], 'late' => [$this->child['uuid'] => '15']]);
        $a = $this->db->one('SELECT * FROM attendances');
        $this->assertSame('RETARD', $a['status']);
        $this->assertSame(15, (int) $a['minutes_late']);
        $this->as($this->teacher)->post('/school/attendance', ['group' => $g['uuid'], 'date' => $day, 'status' => [$this->child['uuid'] => 'PRESENT']]);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM attendances'), 'mise à jour, pas de doublon');
        $this->assertSame('PRESENT', $this->db->value('SELECT status FROM attendances'));
        $this->as($this->teacher)->post('/school/attendance', ['group' => $g['uuid'], 'date' => '2099-01-01', 'status' => [$this->child['uuid'] => 'ABSENT']]);
        $this->assertSame('PRESENT', $this->db->value('SELECT status FROM attendances'), 'futur refusé');
        $sheet = $this->as($this->teacher)->get('/school/attendance', ['group' => $g['uuid'], 'date' => $day])->body;
        foreach (['print-head', 'print-signatures', 'data-print', 'Feuille d\'appel'] as $n) {
            $this->assertStringContainsString($n, $sheet, $n);
        }
        // secrétaire (manage_all) ; antenne voisine : 404
        $this->assertStringContainsString('ALPHA', $this->as($this->sec)->get('/school/attendance', ['group' => $g['uuid'], 'date' => $day])->body);
        $this->as($this->dirB)->get('/school/attendance', ['group' => $g['uuid'], 'date' => $day]);
        $this->as($this->dirB)->post('/school/attendance', ['group' => $g['uuid'], 'date' => $day, 'status' => [$this->child['uuid'] => 'ABSENT']]);
        $this->assertSame('PRESENT', $this->db->value('SELECT status FROM attendances'));
        // un enfant qui n'est pas dans la classe est refusé
        $x = $this->makeChild($this->a, 'Epsilon');
        $this->as($this->sec)->post('/school/attendance', ['group' => $g['uuid'], 'date' => $day, 'status' => [$x['uuid'] => 'PRESENT']]);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM attendances'));
    }

    // ---------- chiffrement : rotation ----------

    public function testKeyRotationReencryptsAndKeepsReadable(): void
    {
        $k1 = random_bytes(32);
        $k2 = random_bytes(32);
        $audit = new \App\Services\AuditLogger($this->db);
        $access = new \App\Services\ClinicalAccess($this->db, new \App\Repositories\ChildRepository($this->db));
        $old = new \App\Services\ClinicalService($this->db, new \App\Core\Crypto(['1' => $k1], '1'), $access, $audit, new \App\Services\AssessmentTemplateService($this->db, $audit));
        $actor = new \App\Services\Actor((int) $this->ortho['id'], ['clinical.create', 'clinical.view'], \App\Services\Scope::all());
        $req = new \App\Core\Request('POST', '/', server: ['REMOTE_ADDR' => '10.0.0.1']);
        $uuid = $old->create($actor, $this->child, 'OBSERVATION', ['title' => 'Avant rotation', 'text' => 'ROTATION-FICTIVE', 'validate_now' => '1'], $req);
        $this->assertStringStartsWith('v1:', (string) $this->db->value('SELECT content_enc FROM clinical_records WHERE uuid = ?', [$uuid]));
        $new = new \App\Services\ClinicalService($this->db, new \App\Core\Crypto(['1' => $k1, '2' => $k2], '2'), $access, $audit, new \App\Services\AssessmentTemplateService($this->db, $audit));
        $this->assertGreaterThanOrEqual(1, $new->rotateKeys());
        $this->assertStringStartsWith('v2:', (string) $this->db->value('SELECT content_enc FROM clinical_records WHERE uuid = ?', [$uuid]));
        $this->assertSame(0, $new->rotateKeys(), 'idempotent');
        $only2 = new \App\Services\ClinicalService($this->db, new \App\Core\Crypto(['2' => $k2], '2'), $access, $audit, new \App\Services\AssessmentTemplateService($this->db, $audit));
        $shown = $only2->show($actor, ['child' => $this->child, 'mode' => 'team'], $uuid, null, $req);
        $this->assertSame('ROTATION-FICTIVE', $shown['content']['text']);
    }

    // ---------- robustesse web ----------

    public function testEscapingCsrfAndNoInlineStyle(): void
    {
        $this->rec($this->ortho, 'OBSERVATION', ['title' => '<script>alert(1)</script>', 'text' => '<img src=x onerror=alert(1)>']);
        $rec = (string) $this->db->value('SELECT uuid FROM clinical_records ORDER BY id DESC LIMIT 1');
        foreach ([$this->url(), $this->url("/records/$rec")] as $path) {
            $r = $this->as($this->ortho)->get($path);
            $this->assertStringNotContainsString('<script>alert(1)</script>', $r->body);
            $this->assertStringNotContainsString('<img src=x', $r->body);
            $this->assertStringNotContainsString(' style="', $r->body);
        }
        $this->assertContains($this->as($this->ortho)->post($this->url('/records'), ['kind' => 'OBSERVATION', 'title' => 'x', 'text' => 'y'], false)->status, [403, 419]);
        $this->assertSame(404, $this->as($this->ortho)->get($this->url('/records/' . Uuid::v4()))->status);
    }

    public function testClinicalRolesStillCannotUseAdministrativeChildRoutes(): void
    {
        $this->assertSame(403, $this->as($this->ortho)->get('/children/' . $this->child['uuid'])->status);
        $this->assertSame(403, $this->as($this->psy)->get('/children')->status);
    }
}
