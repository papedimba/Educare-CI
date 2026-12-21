<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use App\Services\GuardianService;
use Tests\TestCase;

/** Phase 7a : internat. Données fictives. */
final class BoardingTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $dirA;
    private array $dirB;
    private array $surv;
    private array $nurse;
    private array $sec;
    private array $admin;
    private array $child;
    private array $childB;
    private array $parentA;
    private array $parentB;
    private int $linkA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('BD_A');
        $this->b = $this->makeAntenne('BD_B');
        $this->dirA = $this->makeUser('dir.a@bd.local', ['directeur_antenne'], ['BD_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@bd.local', ['directeur_antenne'], ['BD_B'], self::MFA);
        $this->surv = $this->makeUser('surv@bd.local', ['surveillant_internat'], ['BD_A'], self::MFA);
        $this->nurse = $this->makeUser('inf@bd.local', ['infirmier'], ['BD_A'], self::MFA);
        $this->sec = $this->makeUser('sec@bd.local', ['secretaire'], ['BD_A']);
        $this->admin = $this->makeUser('adm@bd.local', ['administrateur'], ['ALL'], self::MFA);
        $this->child = $this->child('BD-1', $this->a);
        $this->childB = $this->child('BD-2', $this->b);
        [$this->parentA, $this->linkA] = $this->parent('pa@bd.local', $this->child);
        [$this->parentB] = $this->parent('pb@bd.local', $this->childB);
    }

    private function child(string $mat, array $ant, string $status = 'INSCRIT'): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => $mat, 'last_name' => 'FICTIF', 'first_name' => $mat, 'birth_date' => '2015-05-05', 'sex' => 'M', 'status' => $status, 'current_antenne_id' => $ant['id'], 'created_at' => $now, 'updated_at' => $now]);
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    /** @return array{0:array<string,mixed>,1:int} */
    private function parent(string $email, array $child): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => substr($email, 0, 4), 'phone' => '+22500000000', 'email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => 1, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions(true, false) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $u = $this->makeUser($email, ['parent'], [], ['user_type' => 'GUARDIAN']);
        $this->db->update('guardians', ['user_id' => $u['id']], ['id' => $gid]);
        return [$u, $link];
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function admit(?array $child = null): string
    {
        $r = $this->as($this->dirA)->post('/boarding/admissions', ['child' => ($child ?? $this->child)['uuid'], 'start_date' => gmdate('Y-m-d', time() - 86400 * 3), 'notes' => 'NOTE-INTERNAT']);
        $this->assertSame(302, $r->status, $r->body);
        return (string) $this->db->value('SELECT uuid FROM boarding_admissions ORDER BY id DESC LIMIT 1');
    }

    private function entry(array $by, string $adm, string $kind, string $text, array $extra = []): int
    {
        return $this->as($by)->post("/boarding/admissions/$adm/entries", $extra + ['kind' => $kind, 'text' => $text])->status;
    }

    // ---- admissions ----

    public function testOnlyManagersAdmitWithinScopeAndOncePerChild(): void
    {
        $this->assertSame(403, $this->as($this->surv)->post('/boarding/admissions', ['child' => $this->child['uuid'], 'start_date' => gmdate('Y-m-d')])->status);
        $this->assertSame(403, $this->as($this->sec)->get('/boarding')->status);
        $this->assertSame(403, $this->as($this->admin)->get('/boarding')->status, 'administrateur : aucun droit internat');
        $this->assertSame(422, $this->as($this->dirB)->post('/boarding/admissions', ['child' => $this->child['uuid'], 'start_date' => gmdate('Y-m-d')])->status, 'enfant d\'une autre antenne');
        $draft = $this->child('BD-3', $this->a, 'ADMIS');
        $this->assertSame(422, $this->as($this->dirA)->post('/boarding/admissions', ['child' => $draft['uuid'], 'start_date' => gmdate('Y-m-d')])->status, 'non inscrit');
        $adm = $this->admit();
        $this->assertSame(422, $this->as($this->dirA)->post('/boarding/admissions', ['child' => $this->child['uuid'], 'start_date' => gmdate('Y-m-d')])->status, 'déjà admis');
        $this->assertStringNotContainsString('NOTE-INTERNAT', (string) $this->db->value('SELECT notes_enc FROM boarding_admissions WHERE uuid = ?', [$adm]), 'notes chiffrées');
        $this->assertSame(404, $this->as($this->dirB)->get("/boarding/admissions/$adm")->status);
        $this->assertStringNotContainsString('BD-1', $this->as($this->dirB)->get('/boarding')->body);
        $this->assertSame(200, $this->as($this->dirA)->get('/boarding/admit', ['q' => 'BD-3'])->status);
    }

    public function testEndRequiresReasonAndBlocksFurtherEntriesAndTransfer(): void
    {
        $adm = $this->admit();
        $this->assertSame(422, $this->as($this->dirA)->post("/boarding/admissions/$adm/end", ['end_date' => gmdate('Y-m-d'), 'reason' => ''])->status);
        $this->assertSame(422, $this->as($this->dirA)->post("/boarding/admissions/$adm/end", ['end_date' => gmdate('Y-m-d', time() - 86400 * 10), 'reason' => 'Sortie avant entrée'])->status);
        // transfert refusé tant que l'admission est active
        $this->as($this->dirA)->post("/children/{$this->child['uuid']}/transfer", ['to_antenne' => $this->b['uuid'], 'reason' => 'Déménagement (fictif)']);
        $t = $this->db->one('SELECT uuid FROM child_transfers ORDER BY id DESC LIMIT 1');
        $this->assertNotNull($t, 'demande de transfert créée');
        $this->as($this->dirB)->post("/children/transfers/{$t['uuid']}/approve");
        $this->assertSame((int) $this->a['id'], (int) $this->db->value('SELECT current_antenne_id FROM children WHERE id = ?', [$this->child['id']]), 'enfant non transféré');
        $this->assertSame('DEMANDE', $this->db->value('SELECT status FROM child_transfers WHERE uuid = ?', [$t['uuid']]));
        $this->assertSame(302, $this->as($this->dirA)->post("/boarding/admissions/$adm/end", ['end_date' => gmdate('Y-m-d'), 'reason' => 'Fin de prise en charge'])->status);
        $this->assertSame('ENDED', $this->db->value('SELECT status FROM boarding_admissions WHERE uuid = ?', [$adm]));
        $this->assertSame(422, $this->entry($this->surv, $adm, 'REPAS', 'x'), 'plus de saisie après la sortie');
        $this->assertSame(302, $this->as($this->dirA)->post('/boarding/admissions', ['child' => $this->child['uuid'], 'start_date' => gmdate('Y-m-d')])->status, 'réadmission possible après sortie');
    }

    // ---- suivi quotidien ----

    public function testEntriesAreEncryptedImmutableAndHealthIsRestricted(): void
    {
        $adm = $this->admit();
        $this->assertSame(302, $this->entry($this->surv, $adm, 'REPAS', 'REPAS-FICTIF'));
        $this->assertStringNotContainsString('REPAS-FICTIF', (string) $this->db->value('SELECT content_enc FROM boarding_entries ORDER BY id DESC LIMIT 1'));
        $this->assertSame(403, $this->entry($this->surv, $adm, 'SANTE', 'x'), 'surveillant : pas de santé');
        $this->assertSame(302, $this->entry($this->nurse, $adm, 'SANTE', 'SANTE-FICTIVE'));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource = 'boarding.health'"));
        // le surveillant ne voit pas la santé ; l'infirmier la voit et sa lecture est journalisée
        $this->assertStringNotContainsString('SANTE-FICTIVE', $this->as($this->surv)->get("/boarding/admissions/$adm")->body);
        $this->assertStringNotContainsString('SANTE-FICTIVE', $this->as($this->dirA)->get("/boarding/admissions/$adm")->body, 'la direction non plus par défaut');
        $this->assertStringContainsString('SANTE-FICTIVE', $this->as($this->nurse)->get("/boarding/admissions/$adm")->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource = 'boarding.health' AND user_id = ?", [$this->nurse['id']]));
        // validations
        $this->assertSame(422, $this->entry($this->surv, $adm, 'BIDON', 'x'));
        $this->assertSame(422, $this->entry($this->surv, $adm, 'REPAS', ''));
        $this->assertSame(422, $this->entry($this->surv, $adm, 'REPAS', 'x', ['entry_date' => gmdate('Y-m-d', time() - 86400 * 20)]), 'antidate limitée');
        $this->assertSame(422, $this->entry($this->surv, $adm, 'REPAS', 'x', ['entry_date' => gmdate('Y-m-d', time() + 86400)]), 'pas de date future');
        // rectification = nouvelle entrée
        $orig = (string) $this->db->value("SELECT uuid FROM boarding_entries WHERE kind = 'REPAS' LIMIT 1");
        $this->assertSame(302, $this->entry($this->surv, $adm, 'REPAS', 'RECTIF', ['corrects' => $orig]));
        $this->assertSame(2, (int) $this->db->value("SELECT COUNT(*) FROM boarding_entries WHERE kind = 'REPAS'"));
        $this->assertSame(404, $this->as($this->dirB)->get("/boarding/admissions/$adm")->status);
        $this->assertSame(404, $this->as($this->makeUser('surv.b@bd.local', ['surveillant_internat'], ['BD_B'], self::MFA))->post("/boarding/admissions/$adm/entries", ['kind' => 'REPAS', 'text' => 'x'])->status);
    }

    public function testIncidentNotifiesDirectionAndCannotBeSharedAtCreation(): void
    {
        $adm = $this->admit();
        $this->assertSame(422, $this->entry($this->surv, $adm, 'INCIDENT', 'INCIDENT-FICTIF', ['visibility' => 'PARENT']), 'incident : partage motivé par la direction seulement');
        $this->assertSame(302, $this->entry($this->surv, $adm, 'INCIDENT', 'INCIDENT-FICTIF'));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject LIKE 'Incident%'", [$this->dirA['id']]));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE body LIKE '%INCIDENT-FICTIF%'"), 'notification générique');
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ?", [$this->dirB['id']]));
    }

    // ---- partage et portail parents ----

    public function testParentSeesOnlyExplicitlySharedEntries(): void
    {
        $adm = $this->admit();
        $this->entry($this->surv, $adm, 'REPAS', 'REPAS-PARTAGE', ['visibility' => 'PARENT']);
        $this->entry($this->surv, $adm, 'TRANSMISSION', 'TRANSMISSION-EQUIPE');
        $this->entry($this->surv, $adm, 'INCIDENT', 'INCIDENT-INTERNE');
        $this->entry($this->nurse, $adm, 'SANTE', 'SANTE-INTERNE');
        $url = "/portal/children/{$this->child['uuid']}/boarding";
        $body = $this->as($this->parentA)->get($url)->body;
        $this->assertStringContainsString('REPAS-PARTAGE', $body);
        foreach (['TRANSMISSION-EQUIPE', 'INCIDENT-INTERNE', 'SANTE-INTERNE'] as $secret) {
            $this->assertStringNotContainsString($secret, $body);
        }
        // partage motivé de l'incident par la direction ; le surveillant ne peut pas partager
        $inc = (string) $this->db->value("SELECT uuid FROM boarding_entries WHERE kind = 'INCIDENT'");
        $this->assertSame(403, $this->as($this->surv)->post("/boarding/entries/$inc/share", ['admission' => $adm, 'share' => '1', 'reason' => 'Information famille'])->status);
        $this->as($this->dirA)->post("/boarding/entries/$inc/share", ['admission' => $adm, 'share' => '1', 'reason' => '']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM boarding_entries WHERE uuid = ?', [$inc]), 'motif obligatoire');
        $this->as($this->dirA)->post("/boarding/entries/$inc/share", ['admission' => $adm, 'share' => '1', 'reason' => 'Information de la famille']);
        $this->assertStringContainsString('INCIDENT-INTERNE', $this->as($this->parentA)->get($url)->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'boarding.entry_shared'"));
        $this->as($this->dirA)->post("/boarding/entries/$inc/share", ['admission' => $adm, 'share' => '0', 'reason' => 'Partage retiré à la demande']);
        $this->assertStringNotContainsString('INCIDENT-INTERNE', $this->as($this->parentA)->get($url)->body);
        // la santé ne se partage jamais : refus applicatif, puis contrainte SQL
        $sante = (string) $this->db->value("SELECT uuid FROM boarding_entries WHERE kind = 'SANTE'");
        $this->as($this->dirA)->post("/boarding/entries/$sante/share", ['admission' => $adm, 'share' => '1', 'reason' => 'Tentative de partage']);
        $this->assertSame('TEAM', $this->db->value('SELECT visibility FROM boarding_entries WHERE uuid = ?', [$sante]));
        try {
            $this->db->execute("UPDATE boarding_entries SET visibility = 'PARENT', shared_by = ?, shared_at = NOW(), share_reason = 'x' WHERE uuid = ?", [$this->dirA['id'], $sante]);
            $this->fail('la santé a été rendue visible des parents');
        } catch (\PDOException $e) {
            $this->assertStringContainsString('ck_be_health', $e->getMessage());
        }
    }

    public function testPortalIsolationAndPerGuardianRight(): void
    {
        $adm = $this->admit();
        $this->entry($this->surv, $adm, 'ACTIVITE', 'ACTIVITE-PARTAGEE', ['visibility' => 'PARENT']);
        $url = "/portal/children/{$this->child['uuid']}/boarding";
        $this->assertSame(200, $this->as($this->parentA)->get($url)->status);
        $this->assertSame(404, $this->as($this->parentB)->get($url)->status, 'parent d\'un autre enfant');
        $this->assertSame(403, $this->as($this->dirA)->get($url)->status, 'personnel sur le portail');
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('UPDATE guardian_permissions SET valid_to = ? WHERE child_guardian_id = ? AND permission_code = ? AND valid_to IS NULL', [$now, $this->linkA, 'portal.boarding.view']);
        $this->assertSame(403, $this->as($this->parentA)->get($url)->status, 'droit retiré');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource = 'portal.boarding' AND user_id = ?", [$this->parentA['id']]), 'consultation parent journalisée (la 2e tentative, refusée, ne l\'est pas)');
    }

    // ---- appel du soir ----

    public function testNightRollCall(): void
    {
        $adm = $this->admit();
        $today = gmdate('Y-m-d');
        $r = $this->as($this->surv)->post('/boarding/nights', ['date' => $today, 'status' => [$adm => 'PRESENT']]);
        $this->assertSame(302, $r->status);
        $this->assertSame('PRESENT', $this->db->value('SELECT status FROM boarding_nights WHERE night_date = ?', [$today]));
        $this->as($this->surv)->post('/boarding/nights', ['date' => $today, 'status' => [$adm => 'PERMISSION']]);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_nights'), 'une ligne par nuit, mise à jour');
        $this->assertSame('PERMISSION', $this->db->value('SELECT status FROM boarding_nights'));
        $this->as($this->surv)->post('/boarding/nights', ['date' => $today, 'status' => [$adm => 'BIDON']]);
        $this->assertSame('PERMISSION', $this->db->value('SELECT status FROM boarding_nights'), 'statut invalide refusé');
        $this->as($this->surv)->post('/boarding/nights', ['date' => gmdate('Y-m-d', time() - 86400 * 20), 'status' => [$adm => 'PRESENT']]);
        $this->as($this->surv)->post('/boarding/nights', ['date' => gmdate('Y-m-d', time() - 86400 * 5), 'status' => [$adm => 'PRESENT']]);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM boarding_nights'), 'avant l\'entrée : refusé');
        // une autre antenne ne peut ni lire ni écrire l'appel
        $other = $this->makeUser('surv.b2@bd.local', ['surveillant_internat'], ['BD_B'], self::MFA);
        $this->as($other)->post('/boarding/nights', ['date' => $today, 'status' => [$adm => 'ABSENT']]);
        $this->assertSame('PERMISSION', $this->db->value('SELECT status FROM boarding_nights'));
        $this->assertStringNotContainsString('BD-1', $this->as($other)->get('/boarding/nights', ['date' => $today])->body);
        $nb = $this->as($this->surv)->get('/boarding/nights', ['date' => $today])->body;
        $this->assertStringContainsString('BD-1', $nb);
        foreach (['print-head', 'print-signatures', 'data-print'] as $n) {
            $this->assertStringContainsString($n, $nb, $n);
        }
        $this->assertSame(403, $this->as($this->admin)->post('/boarding/nights', ['date' => $today, 'status' => [$adm => 'ABSENT']])->status);
        $this->assertSame('PERMISSION', $this->db->value('SELECT status FROM boarding_nights'));
    }

    // ---- direction ----

    public function testDashboardShowsBoardingAggregates(): void
    {
        $adm = $this->admit();
        $this->entry($this->surv, $adm, 'INCIDENT', 'x');
        $body = $this->as($this->dirA)->get('/direction')->body;
        $this->assertStringContainsString('Internat', $body);
        $this->assertStringContainsString('Enfants admis', $body);
        $this->assertStringNotContainsString('BD-1', $body, 'agrégats seulement');
    }
}
