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
use App\Services\Intervention\InterventionService;
use Tests\TestCase;

/** Phase 7e : interventions scolaires. Données fictives. */
final class InterventionTest extends TestCase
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
    private InterventionService $svc;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('IV_A');
        $this->b = $this->makeAntenne('IV_B');
        $this->dirA = $this->makeUser('dir.a@iv.local', ['directeur_antenne'], ['IV_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@iv.local', ['directeur_antenne'], ['IV_B'], self::MFA);
        $this->teacher = $this->makeUser('ens@iv.local', ['educateur_specialise'], ['IV_A'], self::MFA);
        $this->other = $this->makeUser('ens2@iv.local', ['educateur_specialise'], ['IV_A'], self::MFA);
        $this->compta = $this->makeUser('compta@iv.local', ['comptable'], ['IV_A'], self::MFA);
        $this->child = $this->child('IV-1', $this->a);
        $this->child2 = $this->child('IV-2', $this->a);
        [$this->parent, $this->link] = $this->parent('p1@iv.local', $this->child);
        [$this->parent2] = $this->parent('p2@iv.local', $this->child2);
        $this->svc = $this->client()->app->c->get(InterventionService::class);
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

    private function partner(string $name = ''): string
    {
        return $this->svc->createPartner($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'name' => $name ?: 'Ecole fictive ' . Uuid::v4(), 'kind' => 'PRIMAIRE', 'city' => 'Abidjan'], $this->req);
    }

    private function mission(array $over = []): string
    {
        $pu = (string) $this->db->value("SELECT uuid FROM school_partners WHERE name = 'EPP Fictive' LIMIT 1") ?: $this->partner('EPP Fictive');
        return $this->svc->createMission($this->actor($this->dirA), $over + ['partner' => $pu, 'title' => 'Observation en classe', 'mission_date' => gmdate('Y-m-d'), 'start_time' => '08:00', 'end_time' => '10:00'], $this->req);
    }

    private function staffed(): string
    {
        $m = $this->mission();
        $this->svc->assignStaff($this->actor($this->dirA), $m, $this->teacher['uuid'], $this->req);
        return $m;
    }

    public function testVisibilityPartnersAndMissions(): void
    {
        $m = $this->staffed();
        $m2 = $this->mission();
        $this->assertCount(1, $this->svc->missions($this->actor($this->teacher)));
        $this->assertCount(2, $this->svc->missions($this->actor($this->dirA)));
        $this->assertSame([], $this->svc->partners($this->actor($this->teacher)), 'partenaires réservés à la gestion');
        $this->assertSame(200, $this->client()->loginAs($this->teacher)->get("/interventions/missions/$m")->status);
        $this->assertSame(404, $this->client()->loginAs($this->teacher)->get("/interventions/missions/$m2")->status);
        $this->assertSame(404, $this->client()->loginAs($this->other)->get("/interventions/missions/$m")->status);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/interventions/missions/$m")->status, 'autre antenne');
        $this->assertSame(403, $this->client()->loginAs($this->compta)->get('/interventions')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->post('/interventions/partners', [])->status);
        $this->fails(fn () => $this->svc->createPartner($this->actor($this->dirB), ['antenne' => $this->a['uuid'], 'name' => 'Hors', 'kind' => 'AUTRE'], $this->req));
        $this->fails(fn () => $this->svc->createPartner($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'name' => 'EPP Fictive', 'kind' => 'PRIMAIRE'], $this->req)); // doublon
        $this->fails(fn () => $this->svc->createPartner($this->actor($this->dirA), ['antenne' => $this->a['uuid'], 'name' => 'Mail', 'kind' => 'AUTRE', 'contact_email' => 'pas-un-mail'], $this->req));
        $this->fails(fn () => $this->svc->createMission($this->actor($this->dirB), ['partner' => (string) $this->db->value('SELECT uuid FROM school_partners LIMIT 1'), 'title' => 'xxx', 'mission_date' => gmdate('Y-m-d'), 'start_time' => '08:00', 'end_time' => '09:00'], $this->req));
        $this->fails(fn () => $this->mission(['end_time' => '07:00']));
        $pu = (string) $this->db->value("SELECT uuid FROM school_partners WHERE name = 'EPP Fictive' LIMIT 1");
        $this->svc->setPartnerStatus($this->actor($this->dirA), $pu, false, $this->req);
        $this->fails(fn () => $this->svc->createMission($this->actor($this->dirA), ['partner' => $pu, 'title' => 'Inactif', 'mission_date' => gmdate('Y-m-d'), 'start_time' => '08:00', 'end_time' => '09:00'], $this->req)); // partenaire inactif
    }

    public function testStaffChildrenAndLifecycle(): void
    {
        $d = $this->actor($this->dirA);
        $t = $this->actor($this->teacher);
        $m = $this->mission();
        $this->fails(fn () => $this->svc->assignStaff($d, $m, $this->compta['uuid'], $this->req)); // sans intervention.report
        $this->fails(fn () => $this->svc->assignStaff($d, $m, $this->makeUser('ens.b@iv.local', ['educateur_specialise'], ['IV_B'], self::MFA)['uuid'], $this->req)); // autre antenne
        $this->fails(fn () => $this->svc->addChild($d, $m, $this->child('IV-B', $this->b)['uuid'], $this->req));
        $this->svc->addChild($d, $m, $this->child['uuid'], $this->req);
        $this->assertCount(1, $this->svc->children($this->svc->mission($d, $m)));
        $this->svc->assignStaff($d, $m, $this->teacher['uuid'], $this->req);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Interventions scolaires'", [$this->teacher['id']]));
        $this->fails(fn () => $this->svc->markDone($this->actor($this->other), $m, $this->req), HttpException::class); // pas affecté : 404
        $future = $this->mission(['mission_date' => gmdate('Y-m-d', strtotime('+3 days'))]);
        $this->svc->assignStaff($d, $future, $this->teacher['uuid'], $this->req);
        $this->fails(fn () => $this->svc->markDone($t, $future, $this->req)); // à venir
        $rp2 = $this->makeUser('rp2@iv.local', ['responsable_pedagogique'], ['IV_A'], self::MFA); // gère et peut rapporter, mais non affecté
        $this->fails(fn () => $this->svc->markDone($this->actor($rp2), $m, $this->req), HttpException::class);
        $this->svc->markDone($t, $m, $this->req);
        $this->fails(fn () => $this->svc->cancel($d, $m, $this->req)); // réalisée
        $this->fails(fn () => $this->svc->assignStaff($d, $m, $this->other['uuid'], $this->req)); // non planifiée
        $this->svc->cancel($d, $future, $this->req);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM school_mission_reports'));
    }

    public function testReportFourEyesAndEncryption(): void
    {
        $d = $this->actor($this->dirA);
        $t = $this->actor($this->teacher);
        $m = $this->staffed();
        $rp = $this->makeUser('rp@iv.local', ['responsable_pedagogique'], ['IV_A'], self::MFA);
        $this->svc->assignStaff($d, $m, $rp['uuid'], $this->req);
        $rs = $this->client()->app->c->get(\App\Services\Intervention\InterventionReportService::class);
        $in = ['summary' => 'RAPPORT-SECRET-FICTIF déroulement correct de la mission', 'observations' => 'Obs.', 'followup' => 'Suivi.'];
        $this->fails(fn () => $rs->save($t, $m, $in, $this->req)); // mission non réalisée
        $this->svc->markDone($t, $m, $this->req);
        $this->fails(fn () => $rs->save($t, $m, ['summary' => 'court'], $this->req));
        $this->fails(fn () => $rs->save($d, $m, $in, $this->req), HttpException::class); // direction non affectée (pas de intervention.report)
        $rp2 = $this->makeUser('rp2@iv.local', ['responsable_pedagogique'], ['IV_A'], self::MFA);
        $this->fails(fn () => $rs->save($this->actor($rp2), $m, $in, $this->req), HttpException::class); // gestionnaire non affecté
        $rs->save($t, $m, $in, $this->req);
        $this->assertStringNotContainsString('SECRET', (string) $this->db->value('SELECT content_enc FROM school_mission_reports'));
        $mission = $this->svc->mission($t, $m);
        $this->assertSame('RAPPORT-SECRET-FICTIF déroulement correct de la mission', $rs->forMission($t, $mission)['content']['summary']);
        $this->assertNull($this->svc->missions($d)[0]['report_status'], 'brouillon masqué dans la liste');
        $this->assertSame('BROUILLON', $this->svc->missions($t)[0]['report_status']);
        $this->assertNull($rs->forMission($d, $this->svc->mission($d, $m)), 'brouillon invisible des autres');
        $this->assertSame(200, $this->client()->loginAs($this->dirA)->get("/interventions/missions/$m")->status);
        $this->assertStringNotContainsString('RAPPORT-SECRET', $this->client()->loginAs($this->dirA)->get("/interventions/missions/$m")->body);
        $rs->save($t, $m, ['summary' => 'Version 2 du déroulement de la mission'] + $in, $this->req);
        $this->fails(fn () => $rs->validate($d, $m, $this->req)); // pas soumis
        $this->fails(fn () => $rs->submit($this->actor($this->other), $m, $this->req), HttpException::class);
        $rs->submit($t, $m, $this->req);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Interventions scolaires' AND body LIKE '%relecture%'", [$this->dirA['id']]));
        $this->fails(fn () => $rs->save($t, $m, $in, $this->req)); // soumis : non modifiable
        $this->assertStringContainsString('Version 2', $this->client()->loginAs($this->dirA)->get("/interventions/missions/$m")->body, 'soumis visible du relecteur');
        // auteur relecteur : un responsable pédagogique (report + validate) ne valide pas son propre rapport
        $this->fails(fn () => $rs->validate($t, $m, $this->req), HttpException::class); // auteur sans intervention.validate
        $this->db->execute('UPDATE school_mission_reports SET author_id = ?', [$rp['id']]);
        $this->fails(fn () => $rs->validate($this->actor($rp), $m, $this->req)); // son propre rapport
        $this->fails(fn () => $rs->sendBack($this->actor($rp), $m, 'Motif valable', $this->req));
        try {
            $this->db->execute("UPDATE school_mission_reports SET status = 'VALIDE', reviewed_by = author_id, reviewed_at = UTC_TIMESTAMP()");
            $this->fail('CHECK SQL attendu');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
        $this->db->execute('UPDATE school_mission_reports SET author_id = ?', [$this->teacher['id']]);
        $this->fails(fn () => $rs->sendBack($d, $m, 'x', $this->req)); // motif trop court
        $rs->sendBack($d, $m, 'Précisez le déroulement', $this->req);
        $this->assertSame('BROUILLON', $this->db->value('SELECT status FROM school_mission_reports'));
        $this->assertStringContainsString('Précisez', $this->client()->loginAs($this->teacher)->get("/interventions/missions/$m")->body);
        $rs->submit($t, $m, $this->req);
        $rs->validate($d, $m, $this->req);
        $this->assertSame('VALIDE', $this->db->value('SELECT status FROM school_mission_reports'));
        $this->assertSame((int) $this->dirA['id'], (int) $this->db->value('SELECT reviewed_by FROM school_mission_reports'));
        $this->fails(fn () => $rs->save($t, $m, $in, $this->req));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE body LIKE '%RAPPORT-SECRET%'"), 'notifications génériques');
        $this->assertStringContainsString('Version 2', $this->client()->loginAs($this->dirA)->get("/interventions/missions/$m")->body);
        $this->assertSame(404, $this->client()->loginAs($this->dirB)->get("/interventions/missions/$m")->status);
    }

    /** Mission réalisée, rapport validé, avec l'enfant 1 concerné. @return array{0:string,1:\App\Services\Intervention\InterventionReportService} */
    private function validatedReport(): array
    {
        $d = $this->actor($this->dirA);
        $t = $this->actor($this->teacher);
        $m = $this->staffed();
        $this->svc->addChild($d, $m, $this->child['uuid'], $this->req);
        $rs = $this->client()->app->c->get(\App\Services\Intervention\InterventionReportService::class);
        $this->svc->markDone($t, $m, $this->req);
        $rs->save($t, $m, ['summary' => 'DEROULE-PARENT-FICTIF de la mission en classe', 'observations' => 'OBSERVATION-INTERNE-FICTIVE', 'followup' => 'SUITE-PARENT-FICTIVE'], $this->req);
        $rs->submit($t, $m, $this->req);
        $rs->validate($d, $m, $this->req);
        return [$m, $rs];
    }

    public function testParentSharingIsExplicitMotivatedAndExtractOnly(): void
    {
        $d = $this->actor($this->dirA);
        [$m, $rs] = $this->validatedReport();
        $url = '/portal/children/' . $this->child['uuid'] . '/interventions';
        $get = fn (array $parent, string $u = '') => $this->client()->loginAs($parent)->get($u ?: $url);
        $this->assertSame(200, $get($this->parent)->status);
        $this->assertStringNotContainsString('DEROULE-PARENT', $get($this->parent)->body, 'jamais visible par défaut');
        $this->fails(fn () => $rs->share($this->actor($this->teacher), $m, true, 'Bilan présenté', $this->req), HttpException::class); // pas intervention.share
        $this->fails(fn () => $rs->share($d, $m, true, '', $this->req)); // motif
        $this->fails(fn () => $rs->share($this->actor($this->makeUser('dirb2@iv.local', ['directeur_antenne'], ['IV_B'], self::MFA)), $m, true, 'Motif valable', $this->req), HttpException::class); // autre antenne
        $rs->share($d, $m, true, 'Restitution aux familles', $this->req);
        $body = $get($this->parent)->body;
        $this->assertStringContainsString('DEROULE-PARENT-FICTIF', $body);
        $this->assertStringContainsString('SUITE-PARENT-FICTIVE', $body);
        $this->assertStringNotContainsString('OBSERVATION-INTERNE', $body, 'observations jamais partagées');
        $this->assertContains($get($this->parent2, $url)->status, [403, 404]);
        $this->assertStringNotContainsString('DEROULE-PARENT', $this->client()->loginAs($this->parent2)->get('/portal/children/' . $this->child2['uuid'] . '/interventions')->body, 'enfant non concerné');
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND subject = 'Intervention scolaire'", [$this->parent['id']]));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE body LIKE '%DEROULE-PARENT%'"), 'notification générique');
        try {
            $this->db->execute('UPDATE school_mission_reports SET parent_visible = 1, share_reason = NULL');
            $this->fail('CHECK SQL attendu');
        } catch (\PDOException) {
            $this->addToAssertionCount(1);
        }
        $this->db->execute("UPDATE guardian_permissions SET granted = 0 WHERE child_guardian_id = ? AND permission_code = 'portal.intervention.view'", [$this->link]);
        $this->assertContains($get($this->parent)->status, [403, 404]);
        $this->db->execute("UPDATE guardian_permissions SET granted = 1 WHERE child_guardian_id = ? AND permission_code = 'portal.intervention.view'", [$this->link]);
        $rs->share($d, $m, false, 'Retrait demandé', $this->req);
        $this->assertStringNotContainsString('DEROULE-PARENT', $get($this->parent)->body);
        // rapport non validé ou mission sans enfant : pas de partage
        $m2 = $this->staffed();
        $this->svc->addChild($d, $m2, $this->child['uuid'], $this->req);
        $this->svc->markDone($this->actor($this->teacher), $m2, $this->req);
        $rs->save($this->actor($this->teacher), $m2, ['summary' => 'Brouillon de rapport de mission'], $this->req);
        $this->fails(fn () => $rs->share($d, $m2, true, 'Motif valable', $this->req)); // non validé
        $m3 = $this->staffed(); // validé mais aucun enfant concerné
        $this->svc->markDone($this->actor($this->teacher), $m3, $this->req);
        $rs->save($this->actor($this->teacher), $m3, ['summary' => 'Rapport sans enfant concerné'], $this->req);
        $rs->submit($this->actor($this->teacher), $m3, $this->req);
        $rs->validate($d, $m3, $this->req);
        $this->fails(fn () => $rs->share($d, $m3, true, 'Motif valable', $this->req));
    }

    public function testDirectionIndicators(): void
    {
        [$m, $rs] = $this->validatedReport();
        $m2 = $this->staffed();
        $t = $this->actor($this->teacher);
        $this->svc->markDone($t, $m2, $this->req);
        $rs->save($t, $m2, ['summary' => 'Rapport soumis en attente'], $this->req);
        $rs->submit($t, $m2, $this->req);
        $this->db->execute("UPDATE school_mission_reports SET submitted_at = ? WHERE status = 'SOUMIS'", [gmdate('Y-m-d H:i:s', strtotime('-10 days'))]);
        $dash = $this->client()->app->c->get(\App\Services\DirectionDashboardService::class);
        $i = $dash->indicators($this->actor($this->dirA), gmdate('Y-m-01'), gmdate('Y-m-t'))['interventions'];
        $this->assertSame(2, $i['missions']);
        $this->assertSame(1, $i['en_attente']);
        $this->assertSame(1, $i['en_retard']);
        $this->assertSame(1, $i['valides']);
        $this->assertGreaterThanOrEqual(1, $i['partenaires']);
        $other = $dash->indicators($this->actor($this->dirB), gmdate('Y-m-01'), gmdate('Y-m-t'))['interventions'];
        $this->assertSame(0, $other['missions'], 'périmètre respecté');
        $this->assertSame(0, $other['en_attente']);
    }
}
