<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\TestCase;

/** Phase 2 : enfants, admission, inscriptions, responsables, urgences, transferts, isolation. Données fictives uniquement. */
final class ChildrenTest extends TestCase
{
    private array $a;
    private array $b;
    private array $secA;
    private array $secB;
    private array $dirA;
    private array $dirB;
    private array $dg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('CH_A');
        $this->b = $this->makeAntenne('CH_B');
        $this->secA = $this->makeUser('sec.a@ch.local', ['secretaire'], ['CH_A']);
        $this->secB = $this->makeUser('sec.b@ch.local', ['secretaire'], ['CH_B']);
        $mfa = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
        $this->dirA = $this->makeUser('dir.a@ch.local', ['directeur_antenne'], ['CH_A'], $mfa);
        $this->dirB = $this->makeUser('dir.b@ch.local', ['directeur_antenne'], ['CH_B'], $mfa);
        $this->dg = $this->makeUser('dg@ch.local', ['directeur_general'], ['ALL'], $mfa);
    }

    /** @return string uuid */
    private function child(array $user, array $antenne, string $last = 'Fictif', string $first = 'Enfant', string $birth = '2018-04-02'): string
    {
        $r = $this->client()->loginAs($user)->post('/children', [
            'antenne' => $antenne['uuid'], 'last_name' => $last, 'first_name' => $first, 'birth_date' => $birth, 'sex' => 'F',
        ]);
        $this->assertSame(302, $r->status, $r->body);
        return basename((string) $r->headers['Location']);
    }

    private function row(string $uuid): array
    {
        return $this->db->one('SELECT * FROM children WHERE uuid = ?', [$uuid]);
    }

    private function year(): array
    {
        $id = $this->db->insert('school_years', ['uuid' => \App\Core\Uuid::v4(), 'label' => '2099-2100', 'start_date' => '2099-09-01', 'end_date' => '2100-07-31', 'is_current' => 0, 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00']);
        return $this->db->one('SELECT * FROM school_years WHERE id = ?', [$id]);
    }

    private function admit(array $user, string $uuid): void
    {
        $c = $this->client()->loginAs($user);
        $c->post("/children/$uuid/status", ['to' => 'EN_EVALUATION']);
        $c->post("/children/$uuid/status", ['to' => 'ADMIS']);
    }

    public function testCreateGeneratesMatriculeAndHistory(): void
    {
        $u = $this->child($this->secA, $this->a);
        $ch = $this->row($u);
        $this->assertMatchesRegularExpression('/^CESPSY-MEPS25-CR\d{4}$/', $ch['matricule']);
        $this->assertSame('PREINSCRIT', $ch['status']);
        $this->assertSame('FICTIF', $ch['last_name']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM child_status_history WHERE child_id = ?', [$ch['id']]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'child.created' AND entity_id = ?", [$u]));
    }

    public function testMatriculesAreUniqueAndSequential(): void
    {
        $m1 = $this->row($this->child($this->secA, $this->a, 'Un', 'A'))['matricule'];
        $m2 = $this->row($this->child($this->secA, $this->a, 'Deux', 'B'))['matricule'];
        $this->assertNotSame($m1, $m2);
        $this->assertSame((int) substr($m1, -4) + 1, (int) substr($m2, -4));
    }

    public function testDuplicateIdentityRejectedWithGenericMessage(): void
    {
        $this->child($this->secA, $this->a, 'Doublon', 'Test');
        $r = $this->client()->loginAs($this->secB)->post('/children', ['antenne' => $this->b['uuid'], 'last_name' => 'doublon', 'first_name' => 'Test', 'birth_date' => '2018-04-02', 'sex' => 'F']);
        $this->assertSame(422, $r->status);
        $this->assertStringContainsString('existe déjà', $r->body);
        $this->assertStringNotContainsString('Antenne CH_A', $r->body);
    }

    public function testCannotCreateInOtherAntenneOrWithFutureBirth(): void
    {
        $c = $this->client()->loginAs($this->secA);
        $this->assertSame(422, $c->post('/children', ['antenne' => $this->b['uuid'], 'last_name' => 'X', 'first_name' => 'Y', 'birth_date' => '2018-01-01', 'sex' => 'M'])->status);
        $this->assertSame(422, $c->post('/children', ['antenne' => $this->a['uuid'], 'last_name' => 'X', 'first_name' => 'Y', 'birth_date' => '2999-01-01', 'sex' => 'M'])->status);
    }

    public function testAntenneIsolationIdor404(): void
    {
        $u = $this->child($this->secA, $this->a);
        $c = $this->client()->loginAs($this->secB);
        $cd = $this->client()->loginAs($this->dirB);
        foreach (["/children/$u", "/children/$u/edit", "/children/$u/photo"] as $path) {
            $this->assertSame(404, $c->get($path)->status, $path);
        }
        foreach (['status' => ['to' => 'EN_EVALUATION'], 'enroll' => [], 'guardians' => ['last_name' => 'Z'], 'contacts' => [], 'documents' => [], '' => ['last_name' => 'Z']] as $suffix => $data) {
            $this->assertSame(404, $cd->post('/children/' . $u . ($suffix === '' ? '' : "/$suffix"), $data)->status, $suffix);
        }
        $this->assertStringNotContainsString('FICTIF', $c->get('/children')->body);
        $this->assertStringContainsString('FICTIF', $this->client()->loginAs($this->secA)->get('/children')->body);
        $lst = $this->client()->loginAs($this->dg)->get('/children')->body;
        $this->assertStringContainsString('FICTIF', $lst);
        foreach (['print-head', 'data-print', 'Document confidentiel'] as $n) {
            $this->assertStringContainsString($n, $lst, $n);
        }
    }

    public function testClinicalRolesHaveNoChildrenAccessYet(): void
    {
        $u = $this->child($this->secA, $this->a);
        foreach (['educateur_specialise', 'psychologue', 'orthophoniste', 'enseignant', 'infirmier'] as $role) {
            $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM roles WHERE code = ?', [$role]), "rôle $role existant");
            $user = $this->makeUser("$role@ch.local", [$role], ['CH_A'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
            $this->assertSame(403, $this->client()->loginAs($user)->get("/children/$u")->status, $role);
        }
        $this->assertSame(403, $this->client()->loginAs($this->makeUser('nobody@ch.local', [], ['CH_A']))->get('/children')->status);
    }

    public function testDgIsReadOnlyOnChildren(): void
    {
        $u = $this->child($this->secA, $this->a);
        $c = $this->client()->loginAs($this->dg);
        $this->assertSame(200, $c->get("/children/$u")->status);
        $this->assertSame(403, $c->get("/children/$u/edit")->status);
        $this->assertSame(403, $c->post('/children', ['antenne' => $this->a['uuid']])->status);
    }

    public function testShowWritesAccessLog(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->client()->loginAs($this->secA)->get("/children/$u");
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource = 'child.view' AND child_id = ?", [$this->row($u)['id']]));
    }

    public function testChildSheetPrintsWithConfidentialityNoticeAndNoForms(): void
    {
        $u = $this->child($this->dirA, $this->a);
        $body = $this->client()->loginAs($this->dirA)->get("/children/$u")->body;
        foreach (['print-head', 'data-print', 'Document confidentiel'] as $needle) {
            $this->assertStringContainsString($needle, $body, $needle);
        }
    }

    public function testAdmissionWorkflowAndReasonRequired(): void
    {
        $u = $this->child($this->dirA, $this->a);
        $c = $this->client()->loginAs($this->dirA);
        $c->post("/children/$u/status", ['to' => 'ADMIS']); // transition interdite depuis PREINSCRIT
        $this->assertSame('PREINSCRIT', $this->row($u)['status']);
        $c->post("/children/$u/status", ['to' => 'REFUSE', 'reason' => '']); // motif obligatoire
        $this->assertSame('PREINSCRIT', $this->row($u)['status']);
        $c->post("/children/$u/status", ['to' => 'EN_EVALUATION']);
        $c->post("/children/$u/status", ['to' => 'ADMIS']);
        $this->assertSame('ADMIS', $this->row($u)['status']);
        $c->post("/children/$u/status", ['to' => 'INSCRIT']); // INSCRIT uniquement via inscription
        $this->assertSame('ADMIS', $this->row($u)['status']);
        $c->post("/children/$u/status", ['to' => 'REFUSE', 'reason' => 'Dossier incomplet (fictif)']);
        $this->assertSame('REFUSE', $this->row($u)['status']);
        $this->assertGreaterThanOrEqual(4, (int) $this->db->value('SELECT COUNT(*) FROM child_status_history WHERE child_id = ?', [$this->row($u)['id']]));
    }

    public function testSecretaryCannotAdmit(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->assertSame(403, $this->client()->loginAs($this->secA)->post("/children/$u/status", ['to' => 'EN_EVALUATION'])->status);
    }

    public function testEnrollmentAndReenrollment(): void
    {
        $y = $this->year();
        $u = $this->child($this->dirA, $this->a);
        $c = $this->client()->loginAs($this->dirA);
        $c->post("/children/$u/enroll", ['school_year' => $y['uuid']]); // pas encore admis
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM enrollments WHERE child_id = ?', [$this->row($u)['id']]));
        $this->admit($this->dirA, $u);
        $c->post("/children/$u/enroll", ['school_year' => $y['uuid']]);
        $e = $this->db->one('SELECT * FROM enrollments WHERE child_id = ?', [$this->row($u)['id']]);
        $this->assertSame('INSCRIPTION', $e['kind']);
        $this->assertSame('INSCRIT', $this->row($u)['status']);
        $c->post("/children/$u/enroll", ['school_year' => $y['uuid']]); // doublon refusé
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM enrollments WHERE child_id = ?', [$this->row($u)['id']]));
        // sortie puis réinscription sur une autre année
        $c->post("/children/$u/status", ['to' => 'SORTI', 'reason' => 'Fin de cycle (fictif)']);
        $y2 = $this->db->one('SELECT * FROM school_years WHERE id = ?', [$this->db->insert('school_years', ['uuid' => \App\Core\Uuid::v4(), 'label' => '2100-2101', 'start_date' => '2100-09-01', 'end_date' => '2101-07-31', 'is_current' => 0, 'created_at' => '2000-01-01 00:00:00', 'updated_at' => '2000-01-01 00:00:00'])]);
        $c->post("/children/$u/enroll", ['school_year' => $y2['uuid']]);
        $this->assertSame('REINSCRIPTION', $this->db->value("SELECT kind FROM enrollments WHERE child_id = ? AND school_year_id = ?", [$this->row($u)['id'], $y2['id']]));
    }

    public function testEnrollRejectsGroupFromOtherAntenne(): void
    {
        $y = $this->year();
        $now = '2000-01-01 00:00:00';
        $gid = $this->db->insert('classes_groups', ['uuid' => \App\Core\Uuid::v4(), 'antenne_id' => $this->b['id'], 'school_year_id' => $y['id'], 'name' => 'Groupe B', 'kind' => 'GROUPE', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $g = $this->db->one('SELECT uuid FROM classes_groups WHERE id = ?', [$gid]);
        $u = $this->child($this->dirA, $this->a);
        $this->admit($this->dirA, $u);
        $this->client()->loginAs($this->dirA)->post("/children/$u/enroll", ['school_year' => $y['uuid'], 'group' => $g['uuid']]);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM enrollments WHERE child_id = ?', [$this->row($u)['id']]));
    }

    private function addGuardian(string $u, array $extra = []): array
    {
        $r = $this->client()->loginAs($this->secA)->post("/children/$u/guardians", $extra + [
            'last_name' => 'Parent', 'first_name' => 'Fictif', 'phone' => '+22501000000', 'relationship' => 'MERE', 'id_document_no' => 'CI-FICTIF-123456', 'is_primary' => '1', 'has_parental_authority' => '1',
        ]);
        $this->assertSame(302, $r->status);
        return $this->db->one('SELECT cg.* FROM child_guardians cg WHERE cg.child_id = ? ORDER BY cg.id DESC LIMIT 1', [$this->row($u)['id']]);
    }

    public function testGuardianIdEncryptedMaskedAndDefaultPortalRights(): void
    {
        $u = $this->child($this->secA, $this->a);
        $link = $this->addGuardian($u);
        $raw = $this->db->value('SELECT id_document_no FROM guardians WHERE id = ?', [$link['guardian_id']]);
        $this->assertStringNotContainsString('123456', (string) $raw);
        $body = $this->client()->loginAs($this->secA)->get("/children/$u")->body;
        $this->assertStringNotContainsString('CI-FICTIF-123456', $body);
        $this->assertStringContainsString('456', $body, 'les derniers caractères seuls sont visibles');
        // jamais de droit « notes privées / médical » parmi les droits du portail
        $codes = $this->db->all('SELECT permission_code FROM guardian_permissions WHERE child_guardian_id = ?', [$link['id']]);
        foreach ($codes as $r) {
            $this->assertStringNotContainsString('private', $r['permission_code']);
            $this->assertStringNotContainsString('medical', $r['permission_code']);
        }
    }

    public function testOnePrimaryGuardianAndHistorizedRights(): void
    {
        $u = $this->child($this->secA, $this->a);
        $l1 = $this->addGuardian($u);
        $l2 = $this->addGuardian($u, ['last_name' => 'Autre', 'relationship' => 'PERE']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM child_guardians WHERE child_id = ? AND is_primary = 1 AND valid_to IS NULL', [$this->row($u)['id']]));
        $c = $this->client()->loginAs($this->secA);
        $edit = ['last_name' => 'Parent', 'first_name' => 'Fictif', 'phone' => '+22501000000', 'relationship' => 'MERE', 'permissions' => ['portal.invoices.view']];
        $c->post("/children/$u/guardians/{$l1['uuid']}", $edit);
        $c->post("/children/$u/guardians/{$l1['uuid']}", ['permissions' => []] + $edit);
        $rows = $this->db->all("SELECT granted, valid_to FROM guardian_permissions WHERE child_guardian_id = ? AND permission_code = 'portal.invoices.view' ORDER BY id", [$l1['id']]);
        $this->assertGreaterThanOrEqual(2, count($rows), 'historique conservé');
        $this->assertNotNull($rows[0]['valid_to']);
        $this->assertSame(0, (int) end($rows)['granted']);
    }

    public function testEndLinkKeepsHistoryAndRequiresReason(): void
    {
        $u = $this->child($this->secA, $this->a);
        $l = $this->addGuardian($u);
        $c = $this->client()->loginAs($this->secA);
        $c->post("/children/$u/guardians/{$l['uuid']}/end", ['reason' => '']);
        $this->assertNull($this->db->value('SELECT valid_to FROM child_guardians WHERE id = ?', [$l['id']]));
        $c->post("/children/$u/guardians/{$l['uuid']}/end", ['reason' => 'Décision de justice (fictive)']);
        $this->assertNotNull($this->db->value('SELECT valid_to FROM child_guardians WHERE id = ?', [$l['id']]));
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM child_guardians WHERE id = ?', [$l['id']]));
    }

    public function testGuardianLinkIdorAcrossChildren(): void
    {
        $u1 = $this->child($this->secA, $this->a, 'Un', 'A');
        $u2 = $this->child($this->secA, $this->a, 'Deux', 'B');
        $l = $this->addGuardian($u1);
        $c = $this->client()->loginAs($this->secA);
        $this->assertSame(404, $c->get("/children/$u2/guardians/{$l['uuid']}")->status, 'lien d\'un autre enfant');
        $this->assertSame(404, $this->client()->loginAs($this->secB)->get("/children/$u1/guardians/{$l['uuid']}")->status);
    }

    public function testEmergencyContacts(): void
    {
        $u = $this->child($this->secA, $this->a);
        $c = $this->client()->loginAs($this->secA);
        $c->post("/children/$u/contacts", ['name' => 'Oncle Fictif', 'phone' => '+22507000000', 'authorized_pickup' => '1']);
        $c->post("/children/$u/contacts", ['name' => '', 'phone' => 'abc']);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM emergency_contacts WHERE child_id = ?', [$this->row($u)['id']]));
        $cu = $this->db->value('SELECT uuid FROM emergency_contacts WHERE child_id = ?', [$this->row($u)['id']]);
        $this->assertSame(404, $this->client()->loginAs($this->secB)->post("/children/$u/contacts/$cu/delete")->status);
        $c->post("/children/$u/contacts/$cu/delete");
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM emergency_contacts WHERE child_id = ?', [$this->row($u)['id']]));
    }

    private function upload(string $u, string $name, string $content, string $category = 'CERTIFICAT', ?array $user = null, int $err = UPLOAD_ERR_OK): \App\Core\Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($tmp, $content);
        $r = $this->client()->loginAs($user ?? $this->secA)->post("/children/$u/documents", ['category' => $category, 'title' => 'Doc fictif'],
            files: ['file' => ['name' => $name, 'tmp_name' => $tmp, 'size' => strlen($content), 'error' => $err]]);
        @unlink($tmp);
        return $r;
    }

    private function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\nSECRET-CONTENT-FICTIF";
    }

    public function testDocumentEncryptedAtRestAndRoundTrip(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->upload($u, 'certificat.pdf', $this->pdf());
        $d = $this->db->one('SELECT * FROM documents ORDER BY id DESC LIMIT 1');
        $this->assertNotEmpty($d, 'document enregistré');
        $this->assertSame(1, (int) $d['is_encrypted']);
        $found = false;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->docsDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $found = true;
            $this->assertStringNotContainsString('SECRET-CONTENT-FICTIF', (string) file_get_contents($f->getPathname()), 'jamais en clair sur disque');
            $this->assertStringEndsWith('.enc', $f->getFilename());
        }
        $this->assertTrue($found);
        $r = $this->client()->loginAs($this->secA)->get("/children/$u/documents/{$d['uuid']}");
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('SECRET-CONTENT-FICTIF', $r->body);
        $this->assertSame('nosniff', $r->headers['X-Content-Type-Options']);
        $this->assertStringContainsString('attachment', $r->headers['Content-Disposition']);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE resource LIKE 'document.%'"));
    }

    public function testDocumentRejections(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->upload($u, 'evil.pdf', '<?php echo 1;'); // extension pdf, contenu PHP
        $this->upload($u, 'evil.php', $this->pdf());
        $this->upload($u, 'big.pdf', $this->pdf() . str_repeat('A', 6 * 1024 * 1024));
        $this->upload($u, 'x.pdf', $this->pdf(), 'CERTIFICAT', null, UPLOAD_ERR_NO_FILE);
        $this->upload($u, 'x.pdf', $this->pdf(), 'INCONNUE');
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM documents'));
    }

    public function testDocumentAccessControl(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->upload($u, 'c.pdf', $this->pdf());
        $d = $this->db->one('SELECT uuid FROM documents LIMIT 1');
        $this->assertSame(404, $this->client()->loginAs($this->secB)->get("/children/$u/documents/{$d['uuid']}")->status);
        $u2 = $this->child($this->secA, $this->a, 'Autre', 'Enfant');
        $this->assertSame(404, $this->client()->loginAs($this->secA)->get("/children/$u2/documents/{$d['uuid']}")->status, 'document d\'un autre enfant');
        $this->assertSame(403, $this->client()->loginAs($this->secA)->post("/children/$u/documents/{$d['uuid']}/delete")->status, 'secrétaire ne supprime pas');
        $this->client()->loginAs($this->dirA)->post("/children/$u/documents/{$d['uuid']}/delete");
        $this->assertNotNull($this->db->value('SELECT deleted_at FROM documents WHERE uuid = ?', [$d['uuid']]));
        $this->assertSame(404, $this->client()->loginAs($this->secA)->get("/children/$u/documents/{$d['uuid']}")->status);
    }

    public function testDocumentIntegrityCheck(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->upload($u, 'c.pdf', $this->pdf());
        $this->db->execute("UPDATE documents SET sha256 = REPEAT('0', 64)");
        $d = $this->db->one('SELECT uuid FROM documents LIMIT 1');
        $this->assertSame(500, $this->client()->loginAs($this->secA)->get("/children/$u/documents/{$d['uuid']}")->status);
    }

    private function requestTransfer(string $u, array $by, array $to): void
    {
        $this->client()->loginAs($by)->post("/children/$u/transfer", ['to_antenne' => $to['uuid'], 'reason' => 'Déménagement (fictif)']);
    }

    public function testTransferFourEyesAndApproval(): void
    {
        $y = $this->year();
        $u = $this->child($this->dirA, $this->a);
        $this->admit($this->dirA, $u);
        $this->client()->loginAs($this->dirA)->post("/children/$u/enroll", ['school_year' => $y['uuid']]);
        $this->requestTransfer($u, $this->dirA, $this->b);
        $t = $this->db->one('SELECT * FROM child_transfers ORDER BY id DESC LIMIT 1');
        $this->assertSame('DEMANDE', $t['status']);
        // le demandeur (origine) ne peut pas approuver ; l'antenne d'origine ne voit pas la file d'accueil
        $this->assertSame(404, $this->client()->loginAs($this->dirA)->post("/children/transfers/{$t['uuid']}/approve")->status);
        $this->assertSame(403, $this->client()->loginAs($this->secB)->post("/children/transfers/{$t['uuid']}/approve")->status);
        // une demande en double est refusée
        $this->requestTransfer($u, $this->dirA, $this->b);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM child_transfers WHERE status = 'DEMANDE'"));
        // l'antenne d'accueil approuve
        $this->assertSame(200, $this->client()->loginAs($this->dirB)->get('/children/transfers')->status);
        $this->assertSame(302, $this->client()->loginAs($this->dirB)->post("/children/transfers/{$t['uuid']}/approve")->status);
        $ch = $this->row($u);
        $this->assertSame((int) $this->b['id'], (int) $ch['current_antenne_id']);
        $this->assertSame('APPROUVE', $this->db->value('SELECT status FROM child_transfers WHERE id = ?', [$t['id']]));
        $this->assertSame(404, $this->client()->loginAs($this->dirA)->get("/children/$u")->status, 'accès perdu côté origine');
        $this->assertSame(200, $this->client()->loginAs($this->dirB)->get("/children/$u")->status, 'accès côté accueil');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM enrollments WHERE child_id = ? AND antenne_id = ? AND status = 'ACTIVE'", [$ch['id'], $this->b['id']]), 'inscription suit l\'enfant');
    }

    public function testTransferRejectCancelAndNoSameAntenne(): void
    {
        $u = $this->child($this->dirA, $this->a);
        $this->admit($this->dirA, $u);
        $this->requestTransfer($u, $this->dirA, $this->a);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM child_transfers'));
        $this->requestTransfer($u, $this->dirA, $this->b);
        $t = $this->db->one('SELECT * FROM child_transfers LIMIT 1');
        $this->client()->loginAs($this->dirB)->post("/children/transfers/{$t['uuid']}/reject", ['note' => '']);
        $this->assertSame('DEMANDE', $this->db->value('SELECT status FROM child_transfers WHERE id = ?', [$t['id']]), 'motif de refus obligatoire');
        $this->client()->loginAs($this->dirB)->post("/children/transfers/{$t['uuid']}/reject", ['note' => 'Pas de place (fictif)']);
        $this->assertSame('REFUSE', $this->db->value('SELECT status FROM child_transfers WHERE id = ?', [$t['id']]));
        $this->assertSame((int) $this->a['id'], (int) $this->row($u)['current_antenne_id']);
        $this->requestTransfer($u, $this->dirA, $this->b);
        $t2 = $this->db->one("SELECT * FROM child_transfers WHERE status = 'DEMANDE'");
        $this->client()->loginAs($this->dirA)->post("/children/transfers/{$t2['uuid']}/cancel", ['note' => 'Annulée']);
        $this->assertSame('ANNULE', $this->db->value('SELECT status FROM child_transfers WHERE id = ?', [$t2['id']]));
    }

    public function testTransferRequestOutsideScopeIs404(): void
    {
        $u = $this->child($this->secA, $this->a);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->post("/children/$u/transfer", ['to_antenne' => $this->a['uuid'], 'reason' => 'x'])->status);
    }

    public function testPagesAreEscapedAndHeadersPresent(): void
    {
        $u = $this->child($this->secA, $this->a, 'Xss', '<script>alert(1)</script>');
        $r = $this->client()->loginAs($this->secA)->get("/children/$u");
        $this->assertStringNotContainsString('<script>alert(1)</script>', $r->body);
        $this->assertStringContainsString('&lt;script&gt;', $r->body);
        $this->assertStringNotContainsString(' style="', $r->body, 'CSP : pas de style inline');
        $this->assertStringContainsString("default-src 'self'", $r->headers['Content-Security-Policy']);
        $this->assertStringNotContainsString(' style="', $this->client()->loginAs($this->secA)->get('/children')->body);
    }

    public function testStateChangingRoutesRequireCsrf(): void
    {
        $u = $this->child($this->secA, $this->a);
        $r = $this->client()->loginAs($this->dirA)->post("/children/$u/status", ['to' => 'EN_EVALUATION'], false);
        $this->assertContains($r->status, [403, 419]);
    }
}
