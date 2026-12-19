<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Uuid;
use App\Exceptions\ValidationException;
use App\Services\AssessmentTemplateService;
use Tests\TestCase;

/** Phase 3b : modèles d'évaluation versionnés, instantané de grille, période de bilan. Données fictives. */
final class TemplatesTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $psy;
    private array $ortho;
    private array $dirA;
    private array $child;
    private const ITEMS = "Attention conjointe|echelle|0-4\nLangage réceptif|choix|Acquis,En cours,Non acquis\nObservations libres|texte";

    protected function setUp(): void
    {
        parent::setUp();
        $a = $this->makeAntenne('TP_A');
        $this->psy = $this->makeUser('psy@tp.local', ['psychologue'], ['TP_A'], self::MFA);
        $this->ortho = $this->makeUser('ortho@tp.local', ['orthophoniste'], ['TP_A'], self::MFA);
        $this->dirA = $this->makeUser('dir@tp.local', ['directeur_antenne'], ['TP_A'], self::MFA);
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => 'EC-TST-TP1', 'last_name' => 'OMEGA', 'first_name' => 'Fictif', 'birth_date' => '2017-03-03', 'sex' => 'F', 'status' => 'INSCRIT', 'current_antenne_id' => $a['id'], 'created_at' => $now, 'updated_at' => $now]);
        $this->child = $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
        $this->db->insert('child_care_team', ['uuid' => Uuid::v4(), 'child_id' => $id, 'user_id' => $this->ortho['id'], 'role_in_care' => 'ORTHOPHONISTE', 'valid_from' => '2000-01-01 00:00:00', 'active_key' => 1, 'added_by' => $this->ortho['id']]);
    }

    private function as(array $u): \Tests\Support\Client
    {
        return $this->client()->loginAs($u);
    }

    private function tpl(): string
    {
        $r = $this->as($this->psy)->post('/care/templates', ['name' => 'Grille fictive', 'specialty' => 'ORTHOPHONIE', 'items' => self::ITEMS]);
        $this->assertSame(302, $r->status, $r->body);
        return (string) $this->db->value('SELECT uuid FROM assessment_templates ORDER BY id DESC LIMIT 1');
    }

    public function testParseItems(): void
    {
        $items = AssessmentTemplateService::parseItems(self::ITEMS);
        $this->assertCount(3, $items);
        $this->assertSame(['scale', 0, 4], [$items[0]['type'], $items[0]['min'], $items[0]['max']]);
        $this->assertSame(['Acquis', 'En cours', 'Non acquis'], $items[1]['options']);
        $this->assertSame(self::ITEMS, AssessmentTemplateService::itemsToText($items));
        foreach (["x|echelle|4-0", "x|echelle|0-99", "x|choix|seul", "x|inconnu", "", "|texte"] as $bad) {
            try {
                AssessmentTemplateService::parseItems($bad);
                $this->fail("accepté : $bad");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(ValidationException::class);
        AssessmentTemplateService::parseItems(implode("\n", array_fill(0, 41, 'critère|texte')));
    }

    public function testPermissionsAndVersioning(): void
    {
        $this->assertSame(403, $this->as($this->ortho)->get('/care/templates')->status);
        $this->assertSame(403, $this->as($this->dirA)->post('/care/templates', ['name' => 'X', 'items' => 'a|texte'])->status);
        $uuid = $this->tpl();
        $this->assertSame(422, $this->as($this->psy)->post('/care/templates', ['name' => 'Grille fictive', 'items' => 'a|texte'])->status, 'nom unique');
        $this->assertSame(422, $this->as($this->psy)->post('/care/templates', ['name' => 'Autre', 'items' => 'a|echelle|9-1'])->status);
        $r = $this->as($this->psy)->post("/care/templates/$uuid", ['specialty' => '', 'items' => "Nouveau critère|echelle|0-10"]);
        $this->assertSame(302, $r->status, $r->body);
        $this->assertSame('RETIRE', $this->db->value('SELECT status FROM assessment_templates WHERE uuid = ?', [$uuid]));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM assessment_templates WHERE name = 'Grille fictive' AND status = 'ACTIF' AND version = 2"));
        // l'ancienne version n'est plus modifiable
        $this->assertSame(422, $this->as($this->psy)->post("/care/templates/$uuid", ['items' => 'z|texte'])->status);
        $this->assertSame(2, (int) $this->db->value("SELECT COUNT(*) FROM assessment_templates WHERE name = 'Grille fictive'"), 'pas de 3e version depuis une version retirée');
        $this->assertGreaterThanOrEqual(2, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action LIKE 'template.%'"));
    }

    private function evalUrl(): string
    {
        return '/care/children/' . $this->child['uuid'] . '/records';
    }

    public function testEvaluationWithGridKeepsSnapshot(): void
    {
        $uuid = $this->tpl();
        $form = $this->as($this->ortho)->get($this->evalUrl() . '/new', ['kind' => 'EVALUATION', 'template' => $uuid]);
        $this->assertSame(200, $form->status);
        $this->assertStringContainsString('Attention conjointe', $form->body);
        $c = $this->as($this->ortho);
        $this->assertSame(422, $c->post($this->evalUrl(), ['kind' => 'EVALUATION', 'title' => 'Éval', 'template' => $uuid, 'answers' => ['i1' => '9'], 'validate_now' => '1'])->status, 'hors échelle');
        $this->assertSame(422, $c->post($this->evalUrl(), ['kind' => 'EVALUATION', 'title' => 'Éval', 'template' => $uuid, 'answers' => [], 'validate_now' => '1'])->status, 'au moins un critère');
        $this->assertSame(422, $c->post($this->evalUrl(), ['kind' => 'EVALUATION', 'title' => 'Éval', 'template' => $uuid, 'answers' => ['i2' => 'Inconnu']])->status, 'choix invalide');
        $r = $c->post($this->evalUrl(), ['kind' => 'EVALUATION', 'title' => 'Éval', 'template' => $uuid, 'answers' => ['i1' => '3', 'i2' => 'En cours'], 'validate_now' => '1']);
        $this->assertSame(302, $r->status, $r->body);
        $rec = basename((string) $r->headers['Location']);
        $this->assertNotNull($this->db->value('SELECT template_id FROM clinical_records WHERE uuid = ?', [$rec]));
        $this->assertStringNotContainsString('Attention conjointe', (string) $this->db->value('SELECT content_enc FROM clinical_records WHERE uuid = ?', [$rec]), 'grille et réponses chiffrées');
        // nouvelle version du modèle : l'ancienne évaluation reste lisible avec sa grille d'origine
        $this->as($this->psy)->post("/care/templates/$uuid", ['items' => 'Tout autre critère|texte']);
        $show = $this->as($this->ortho)->get($this->evalUrl() . "/$rec");
        $this->assertStringContainsString('Attention conjointe', $show->body);
        $this->assertStringContainsString('3 / 4', $show->body);
        $this->assertStringNotContainsString('Tout autre critère', $show->body);
        // le modèle retiré ne peut plus servir à une nouvelle évaluation
        $this->assertSame(422, $c->post($this->evalUrl(), ['kind' => 'EVALUATION', 'title' => 'Éval', 'template' => $uuid, 'answers' => ['i1' => '1']])->status);
    }

    public function testDraftKeepsItsGridOnUpdate(): void
    {
        $uuid = $this->tpl();
        $c = $this->as($this->ortho);
        $rec = basename((string) $c->post($this->evalUrl(), ['kind' => 'EVALUATION', 'title' => 'Brouillon', 'template' => $uuid, 'answers' => ['i1' => '2']])->headers['Location']);
        $this->as($this->psy)->post("/care/templates/$uuid", ['items' => 'Autre|texte']);
        $r = $c->post($this->evalUrl() . "/$rec", ['title' => 'Brouillon bis', 'answers' => ['i1' => '4'], 'visibility' => 'TEAM']);
        $this->assertSame(302, $r->status);
        $show = $c->get($this->evalUrl() . "/$rec")->body;
        $this->assertStringContainsString('4 / 4', $show);
        $this->assertStringContainsString('Attention conjointe', $show);
    }

    public function testBilanPeriodValidation(): void
    {
        $c = $this->as($this->ortho);
        $base = ['kind' => 'BILAN', 'title' => 'Bilan', 'text' => 'Texte fictif'];
        $this->assertSame(422, $c->post($this->evalUrl(), $base + ['period_start' => '2030-02-30'])->status);
        $this->assertSame(422, $c->post($this->evalUrl(), $base + ['period_start' => '2030-03-01', 'period_end' => '2030-01-01'])->status);
        $r = $c->post($this->evalUrl(), $base + ['period_start' => '2030-01-01', 'period_end' => '2030-03-01']);
        $this->assertSame(302, $r->status, $r->body);
        $this->assertStringContainsString('2030-01-01', $c->get((string) $r->headers['Location'])->body);
    }
}
