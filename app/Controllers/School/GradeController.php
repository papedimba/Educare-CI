<?php
declare(strict_types=1);

namespace App\Controllers\School;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\SchoolService;

final class GradeController extends BaseController
{
    private function svc(): SchoolService
    {
        return $this->c->get(SchoolService::class);
    }

    private function period(Request $r): string
    {
        $p = $r->str('period', 'T1');
        return isset(SchoolService::PERIODS[$p]) ? $p : 'T1';
    }

    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $groups = $this->svc()->groups($actor);
        $sel = $r->str('group');
        $data = ['title' => 'Notes', 'groups' => $groups, 'sel' => $sel, 'period' => $this->period($r), 'periods' => SchoolService::PERIODS, 'subject' => $r->str('subject'), 'subjects' => [], 'sheet' => null];
        if ($sel !== '') {
            $g = $this->svc()->group($actor, $sel);
            $data['subjects'] = $this->svc()->subjects($g);
            if ($data['subject'] !== '') {
                $data['sheet'] = $this->svc()->sheet($actor, $sel, $data['period'], $data['subject']);
            }
        }
        return $this->view('school/grades', $data);
    }

    public function save(Request $r): Response
    {
        $group = $r->str('group');
        $period = $this->period($r);
        $subject = $r->str('subject');
        try {
            $n = $this->svc()->saveGrades($this->actor($r), $group, $period, $subject, (array) ($r->post['score'] ?? []), (array) ($r->post['comment'] ?? []), $r);
            $this->flash('success', "$n ligne(s) enregistrée(s).");
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/school/grades?' . http_build_query(['group' => $group, 'period' => $period, 'subject' => $subject]));
    }

    public function reports(Request $r): Response
    {
        $actor = $this->actor($r);
        $period = $this->period($r);
        $g = $this->svc()->group($actor, $r->params['uuid']);
        return $this->view('school/reports', ['title' => 'Bulletins — ' . $g['name'], 'g' => $g, 'period' => $period, 'periods' => SchoolService::PERIODS, 'rows' => $this->svc()->reportList($actor, $r->params['uuid'], $period)]);
    }

    public function report(Request $r): Response
    {
        $actor = $this->actor($r);
        $rep = $this->svc()->report($actor, $r->params['uuid'], $r->params['item'], $this->period($r));
        return $this->view('school/report', [
            'title' => 'Bulletin — ' . $rep['child']['last_name'] . ' ' . $rep['child']['first_name'], 'rep' => $rep, 'periods' => SchoolService::PERIODS,
            'canValidate' => $actor->can('school.report.validate'), 'canPublish' => $actor->can('school.report.publish'),
        ]);
    }

    private function act(Request $r, callable $fn, string $ok): Response
    {
        $period = $this->period($r);
        try {
            $fn($period);
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/school/groups/' . $r->params['uuid'] . '/reports/' . $r->params['item'] . '?period=' . $period);
    }

    public function saveReport(Request $r): Response
    {
        return $this->act($r, fn ($p) => $this->svc()->saveAppreciation($this->actor($r), $r->params['uuid'], $r->params['item'], $p, $r->str('appreciation'), $r), 'Appréciation enregistrée.');
    }

    public function validateReport(Request $r): Response
    {
        return $this->act($r, fn ($p) => $this->svc()->validate($this->actor($r), $r->params['uuid'], $r->params['item'], $p, $r), 'Bulletin validé : notes verrouillées.');
    }

    public function publishReport(Request $r): Response
    {
        $publish = $r->str('publish') === '1';
        return $this->act($r, function ($p) use ($r, $publish): void {
            $this->svc()->setPublished($this->actor($r), $r->params['uuid'], $r->params['item'], $p, $publish, $r->str('reason'), $r);
            if ($publish) {
                $c = $this->c->get(\App\Core\Database::class)->one('SELECT c.id, c.uuid FROM report_cards rc JOIN children c ON c.id = rc.child_id WHERE rc.uuid = ?', [$r->params['item']]);
                if ($c !== null) {
                    $this->c->get(\App\Services\Portal\NotificationService::class)->notifyGuardiansOfChild((int) $c['id'], 'Nouveau bulletin disponible', 'Un bulletin a été publié dans votre espace parent.', '/portal/children/' . $c['uuid'] . '/reportcards', 'portal.documents.view');
                }
            }
        }, $publish ? 'Bulletin publié aux parents (acte journalisé).' : 'Publication retirée.');
    }
}
