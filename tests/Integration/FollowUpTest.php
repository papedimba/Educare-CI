<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use Tests\TestCase;

/** Phase 3b : chronologie de l'enfant et échéances de suivi. Données fictives. */
final class FollowUpTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $ortho;
    private array $ortho2;
    private array $psy;
    private array $teacher;
    private array $dirA;
    private array $dirB;
    private array $nurse;
    private array $child;

    protected function setUp(): void
    {
        parent::setUp();
        $a = $this->makeAntenne('FU_A');
        $this->makeAntenne('FU_B');
        $this->ortho = $this->makeUser('ortho@fu.local', ['orthophoniste'], ['FU_A'], self::MFA);
        $this->ortho2 = $this->makeUser('ortho2@fu.local', ['orthophoniste'], ['FU_A'], self::MFA);
        $this->psy = $this->makeUser('psy@fu.local', ['psychologue'], ['FU_A'], self::MFA);
        $this->teacher = $this->makeUser('ens@fu.local', ['enseignant'], ['FU_A'], self::MFA);
        $this->nurse = $this->makeUser('inf@fu.local', ['infirmier'], ['FU_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@fu.local', ['directeur_antenne'], ['FU_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@fu.local', ['directeur_antenne'], ['FU_B'], self::MFA);
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'EC-TST-FU1', 'last_name' => 'KAPPA', 'first_name' => 'Fictif', 'birth_date' => '2017-03-03', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $this->child = $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
        foreach ([$this->ortho, $this->psy, $this->teacher, $this->nurse] as $u) {
            $this->db->insert('child_care_team', ['uuid' => Uuid::v4(), 'child_id' => $id, 'user_id' => $u['id'], 'role_in_care' => 'AUTRE', 'valid_from' => '2000-01-01 00:00:00', 'active_key' => 1, 'added_by' => $u['id']]);
        }
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function ppa(string $review, string $status = 'ACTIF'): void
    {
        $this->db->insert('ppa', ['uuid' => Uuid::v4(), 'child_id' => $this->child['id'], 'version' => 1, 'status' => $status, 'start_date' => '2030-01-01', 'review_date' => $review, 'created_by' => $this->ortho['id'], 'validated_by' => $this->psy['id'], 'validated_at' => gmdate('Y-m-d H:i:s'), 'active_key' => $status === 'ACTIF' ? 1 : null, 'created_at' => gmdate('Y-m-d H:i:s')]);
    }

    private function record(array $u, string $kind, string $title, array $extra = []): void
    {
        $r = $this->as($u)->post('/care/children/' . $this->child['uuid'] . '/records', $extra + ['kind' => $kind, 'title' => $title, 'text' => 'Texte fictif', 'visibility' => 'TEAM', 'validate_now' => '1']);
        $this->assertSame(302, $r->status, $r->body);
    }

    public function testDueListFlagsAndFollowsAccessRights(): void
    {
        $body = $this->as($this->ortho)->get('/care/due')->body;
        $this->assertStringContainsString('KAPPA', $body);
        $this->assertStringContainsString('Aucun PPA actif', $body);
        $this->assertStringContainsString('Aucun bilan validé', $body);
        // un enseignant ne lit pas les bilans : le rappel ne révèle pas leur existence ou absence
        $t = $this->as($this->teacher)->get('/care/due')->body;
        $this->assertStringContainsString('Aucun PPA actif', $t);
        $this->assertStringNotContainsString('Aucun bilan validé', $t);
        $this->assertStringNotContainsString('Dernier bilan du', $t);
        // hors équipe / autre antenne : rien
        $this->assertStringNotContainsString('KAPPA', $this->as($this->ortho2)->get('/care/due')->body);
        $this->assertStringNotContainsString('KAPPA', $this->as($this->dirB)->get('/care/due')->body);
        $this->assertStringContainsString('KAPPA', $this->as($this->dirA)->get('/care/due')->body, 'supervision de l\'antenne');
        // PPA à revoir bientôt
        $this->ppa(gmdate('Y-m-d', strtotime('+10 days')));
        $this->assertStringContainsString('Revue du PPA le', $this->as($this->ortho)->get('/care/due')->body);
        // tout est à jour : plus d'échéance
        $this->db->execute("UPDATE ppa SET review_date = ?", [gmdate('Y-m-d', strtotime('+120 days'))]);
        $this->record($this->ortho, 'BILAN', 'Bilan fictif');
        $this->assertStringNotContainsString('KAPPA', $this->as($this->ortho)->get('/care/due')->body);
        // un bilan ancien redevient une échéance
        $this->db->execute("UPDATE clinical_records SET occurred_at = ? WHERE kind = 'BILAN'", [gmdate('Y-m-d H:i:s', strtotime('-200 days'))]);
        $this->assertStringContainsString('plus de 180 jours', $this->as($this->ortho)->get('/care/due')->body);
        // PPA en retard
        $this->db->execute("UPDATE ppa SET review_date = ?", [gmdate('Y-m-d', strtotime('-3 days'))]);
        $this->assertStringContainsString('en retard', $this->as($this->ortho)->get('/care/due')->body);
        $this->assertSame(403, $this->as($this->makeUser('sec@fu.local', ['secretaire'], ['FU_A']))->get('/care/due')->status);
    }

    public function testTimelineRespectsVisibilityAndExcludesMedical(): void
    {
        $this->record($this->ortho, 'OBSERVATION', 'OBS-EQUIPE-FICTIVE');
        $this->record($this->psy, 'OBSERVATION', 'NOTE-PRIVEE-PSY', ['visibility' => 'PRIVATE']);
        $this->record($this->nurse, 'MEDICAL', 'DONNEE-MEDICALE-FICTIVE');
        $this->ppa('2031-01-01', 'ACTIF');
        $sid = $this->db->insert('therapy_sessions', ['uuid' => Uuid::v4(), 'antenne_id' => $this->child['current_antenne_id'], 'therapist_id' => $this->ortho['id'], 'specialty' => 'ORTHOPHONIE', 'kind' => 'INDIVIDUELLE', 'starts_at' => '2030-02-01 09:00:00', 'ends_at' => '2030-02-01 09:45:00', 'status' => 'REALISEE', 'created_by' => $this->ortho['id'], 'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $this->db->insert('session_participants', ['session_id' => $sid, 'child_id' => $this->child['id'], 'attendance' => 'PRESENT']);
        $url = '/care/children/' . $this->child['uuid'] . '/timeline';
        $r = $this->as($this->ortho)->get($url);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('OBS-EQUIPE-FICTIVE', $r->body);
        $this->assertStringContainsString('PPA v1', $r->body);
        $this->assertStringContainsString('Séance Orthophonie', $r->body);
        $this->assertStringNotContainsString('NOTE-PRIVEE-PSY', $r->body);
        $this->assertStringNotContainsString('DONNEE-MEDICALE-FICTIVE', $r->body);
        // même l'auteur de la donnée médicale ne la voit pas dans la frise ; l'auteur de la note privée oui
        $this->assertStringNotContainsString('DONNEE-MEDICALE-FICTIVE', $this->as($this->nurse)->get($url)->body);
        $this->assertStringContainsString('NOTE-PRIVEE-PSY', $this->as($this->psy)->get($url)->body);
        // supervision : lit la frise (journalisé), mais jamais la note privée
        $d = $this->as($this->dirA)->get($url);
        $this->assertSame(200, $d->status);
        $this->assertStringNotContainsString('NOTE-PRIVEE-PSY', $d->body);
        $this->assertGreaterThanOrEqual(1, (int) $this->db->value("SELECT COUNT(*) FROM access_logs WHERE user_id = ? AND resource LIKE 'care.timeline.%'", [$this->dirA['id']]));
        // hors équipe, autre antenne : 404
        $this->assertSame(404, $this->as($this->ortho2)->get($url)->status);
        $this->assertSame(404, $this->as($this->dirB)->get($url)->status);
    }
}
