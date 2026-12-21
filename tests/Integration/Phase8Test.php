<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\DirectionDashboardService;
use App\Services\GuardianService;
use Tests\TestCase;

/** Phase 8 : graphiques de direction (agrégats dans le périmètre) et page enfant de l'Espace Parents. Données fictives. */
final class Phase8Test extends TestCase
{
    private array $a;
    private array $b;
    private array $dirA;
    private array $dg;
    private array $therapist;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('P8_A');
        $this->b = $this->makeAntenne('P8_B');
        $mfa = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
        $this->dirA = $this->makeUser('dir.a@p8.local', ['directeur_antenne'], ['P8_A'], $mfa);
        $this->dg = $this->makeUser('dg@p8.local', ['directeur_general'], ['ALL'], $mfa);
        $this->therapist = $this->makeUser('th@p8.local', ['orthophoniste'], ['P8_A', 'P8_B'], $mfa);
    }

    private function actor(array $u): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], $ac->permissionsFor((int) $u['id']), $ac->scopeFor((int) $u['id']));
    }

    private function session(array $antenne, string $status, string $when, string $spec = 'ORTHOPHONIE'): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('therapy_sessions', ['uuid' => Uuid::v4(), 'antenne_id' => $antenne['id'], 'therapist_id' => $this->therapist['id'], 'specialty' => $spec, 'kind' => 'INDIVIDUELLE', 'starts_at' => $when . ' 09:00:00', 'ends_at' => $when . ' 10:00:00', 'status' => $status, 'created_by' => $this->therapist['id'], 'created_at' => $now, 'updated_at' => $now]);
    }

    public function testChartHelpersEscapeAndHandleEmptyData(): void
    {
        $svg = chart_columns(['<b>x</b>'], [['name' => 'S"1', 'class' => 'green', 'values' => [0]]], 'Titre <i>');
        $this->assertStringNotContainsString('<b>x</b>', $svg);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $svg);
        $this->assertStringNotContainsString('<i>', $svg);
        $this->assertStringNotContainsString('style=', $svg);
        $this->assertStringContainsString('role="img"', $svg);
        $donut = chart_donut([['label' => 'Vide', 'value' => 0, 'class' => 'green']], 'Anneau');
        $this->assertStringContainsString('>0</text>', $donut);
        $this->assertStringNotContainsString('donut-green', $donut);
        $full = chart_donut([['label' => 'A<script>', 'value' => 3, 'class' => 'green'], ['label' => 'B', 'value' => 1, 'class' => 'orange']], 'Anneau');
        $this->assertStringContainsString('donut-green', $full);
        $this->assertStringNotContainsString('<script>', $full);
    }

    public function testSessionTrendIsScopedAndCoversSixMonths(): void
    {
        $day = gmdate('Y-m') . '-10';
        $this->session($this->a, 'REALISEE', $day);
        $this->session($this->a, 'ANNULEE', $day);
        $this->session($this->b, 'REALISEE', $day);
        $svc = $this->client()->app->c->get(DirectionDashboardService::class);
        $to = gmdate('Y-m-d');
        $mine = $svc->sessionTrend($this->actor($this->dirA), $to);
        $this->assertCount(6, $mine);
        $this->assertSame(gmdate('Y-m'), $mine[5]['month']);
        $this->assertSame(1, $mine[5]['REALISEE'], 'antenne B exclue du périmètre');
        $this->assertSame(1, $mine[5]['ANNULEE']);
        $all = $svc->sessionTrend($this->actor($this->dg), $to);
        $this->assertSame(2, $all[5]['REALISEE']);
        $old = $this->db->insert('therapy_sessions', ['uuid' => Uuid::v4(), 'antenne_id' => $this->a['id'], 'therapist_id' => $this->therapist['id'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => gmdate('Y-m-d', strtotime('-8 months')) . ' 09:00:00', 'ends_at' => gmdate('Y-m-d', strtotime('-8 months')) . ' 10:00:00', 'status' => 'REALISEE', 'created_by' => $this->therapist['id'], 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $this->assertGreaterThan(0, $old);
        $this->assertSame(1, array_sum(array_column($svc->sessionTrend($this->actor($this->dirA), $to), 'REALISEE')), 'séance hors fenêtre ignorée');
    }

    public function testDirectionPageRendersChartsWithoutLeakingNames(): void
    {
        $this->session($this->a, 'REALISEE', gmdate('Y-m') . '-05', 'PSYCHOMOTRICITE');
        $r = $this->client()->loginAs($this->dirA)->get('/direction', ['preset' => 'year']);
        $this->assertStringContainsString('print-head', $r->body);
        $this->assertSame(200, $r->status, $r->body);
        $this->assertStringContainsString('<svg class="chart"', $r->body);
        $this->assertStringContainsString('chart-donut', $r->body);
        $this->assertStringContainsString('Psychomotricité', $r->body);
        $this->assertStringNotContainsString('style=', $r->body);
        $this->assertStringContainsString('Impayés', $r->body, 'directeur d\'antenne : reports.finance');
        $resp = $this->makeUser('resp@p8.local', ['responsable_departement'], ['P8_A'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $r2 = $this->client()->loginAs($resp)->get('/direction');
        $this->assertSame(200, $r2->status);
        $this->assertStringContainsString('<svg class="chart"', $r2->body);
        $this->assertStringNotContainsString('Impayés', $r2->body, 'finances réservées à reports.finance');
        $this->assertSame(200, $this->client()->loginAs($this->dg)->get('/direction')->status);
    }

    // ---- Espace Parents ----

    /** @return array{0:array<string,mixed>,1:array<string,mixed>,2:int} */
    private function family(): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $cid = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'P8-1', 'last_name' => 'FICTIF', 'first_name' => 'Awa', 'birth_date' => '2015-05-05', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $this->a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $child = $this->db->one('SELECT * FROM children WHERE id = ?', [$cid]);
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => 'Pa', 'phone' => '+22500000000', 'email' => 'pa@p8.local', 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $cid, 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => 1, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions(true, false) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $u = $this->makeUser('pa@p8.local', ['parent'], [], ['user_type' => 'GUARDIAN']);
        $this->db->update('guardians', ['user_id' => $u['id']], ['id' => $gid]);
        return [$u, $child, $link];
    }

    private function appointment(array $child, string $kind, string $when, string $status = 'CONFIRME'): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('appointments', ['uuid' => Uuid::v4(), 'antenne_id' => $this->a['id'], 'kind' => $kind, 'starts_at' => $when, 'ends_at' => gmdate('Y-m-d H:i:s', strtotime($when) + 3600), 'status' => $status, 'child_id' => $child['id'], 'organizer_id' => $this->therapist['id'], 'created_at' => $now, 'updated_at' => $now]);
    }

    public function testParentChildPageShowsOnlyAllowedPreviews(): void
    {
        [$parent, $child, $link] = $this->family();
        $this->appointment($child, 'SYNTHESE_EQUIPE', gmdate('Y-m-d H:i:s', strtotime('+1 day')));
        $this->appointment($child, 'REUNION_PARENTS', gmdate('Y-m-d H:i:s', strtotime('+3 days')));
        $this->appointment($child, 'BILAN', gmdate('Y-m-d H:i:s', strtotime('-3 days')));
        $url = '/portal/children/' . $child['uuid'];
        $r = $this->client()->loginAs($parent)->get($url);
        $this->assertSame(200, $r->status, $r->body);
        $this->assertStringContainsString('Prochain rendez-vous', $r->body);
        $this->assertStringContainsString('Réunion avec les parents', $r->body);
        $this->assertStringNotContainsString('Synthèse d', $r->body, 'rendez-vous internes jamais montrés aux parents');
        $this->assertStringContainsString('>AF<', $r->body, 'initiales, aucune photo');
        $this->assertStringNotContainsString('child-photo', $r->body);
        $this->assertStringNotContainsString('/photo', $r->body);

        $this->db->execute("UPDATE guardian_permissions SET granted = 0 WHERE child_guardian_id = ? AND permission_code = 'portal.appointments.view'", [$link]);
        $r2 = $this->client()->loginAs($parent)->get($url);
        $this->assertSame(200, $r2->status);
        $this->assertStringNotContainsString('Prochain rendez-vous', $r2->body);
        $this->assertStringNotContainsString('Réunion avec les parents', $r2->body);
    }

    public function testSummaryServiceHonoursPermissionsItself(): void
    {
        [, $child, $link] = $this->family();
        $this->appointment($child, 'REUNION_PARENTS', gmdate('Y-m-d H:i:s', strtotime('+2 days')));
        $svc = $this->client()->app->c->get(\App\Services\Portal\PortalService::class);
        $guardian = $this->db->one('SELECT g.* FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id WHERE cg.id = ?', [$link]);
        $base = ['child_id' => $child['id'], 'guardian' => $guardian];
        $this->assertNotNull($svc->summary($base + ['perms' => ['portal.appointments.view' => true]])['next_appointment']);
        $this->assertNull($svc->summary($base + ['perms' => ['portal.appointments.view' => false]])['next_appointment'], 'le service refuse sans droit, indépendamment de la vue');
        $this->assertNull($svc->summary($base + ['perms' => []])['next_appointment']);
        $this->assertSame(0, $svc->summary($base + ['perms' => ['portal.followups.view' => false]])['followups_unread']);
    }

    public function testParentHomeIsTheChildDashboardWithoutSensitiveExtras(): void
    {
        [$parent, $child] = $this->family();
        // enfant d'une autre famille : jamais visible dans le sélecteur
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'P8-AUTRE', 'last_name' => 'AUTREFAMILLE', 'first_name' => 'Zoe', 'birth_date' => '2016-01-01', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $this->a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $r = $this->client()->loginAs($parent)->get('/portal');
        $this->assertSame(200, $r->status, $r->body);
        $this->assertStringContainsString('Espace Parents', $r->body);
        $this->assertStringContainsString('Mes enfants', $r->body);
        $this->assertStringContainsString('FICTIF Awa', $r->body);
        $this->assertStringContainsString('Tableau de bord', $r->body);
        $this->assertStringContainsString('class="pa-bottom', $r->body);
        $this->assertStringNotContainsString('AUTREFAMILLE', $r->body);
        $this->assertStringNotContainsString('P8-AUTRE', $r->body);
        foreach (['TSA', 'spectre', 'autisme', 'Évolution globale', '78 %'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $r->body, "jamais de diagnostic ni de chiffre inventé : $forbidden");
        }
        $this->assertStringNotContainsString('1' . '999-', $r->body, 'la date de naissance n\'est pas affichée');
        $this->assertSame(200, $this->client()->loginAs($parent)->get('/portal/children/' . $child['uuid'])->status);
    }
}
