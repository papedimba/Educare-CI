<?php
declare(strict_types=1);

namespace App\Controllers\Coaching;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Coaching\CoachingService;
use App\Services\Coaching\CoachingWorkshopService;

/** Coaching parental. Contrôleur fin : permissions, périmètre, appartenance et partage sont vérifiés dans les services. */
final class CoachingController extends BaseController
{
    private function cases(): CoachingService
    {
        return $this->c->get(CoachingService::class);
    }

    private function ws(): CoachingWorkshopService
    {
        return $this->c->get(CoachingWorkshopService::class);
    }

    private function go(callable $fn, string $ok, string $to): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    public function index(Request $r): Response
    {
        $a = $this->actor($r);
        $m = $a->can('coaching.manage');
        [$cond, $p] = $a->scope->sql('id');
        $db = $this->c->get(Database::class);
        $coaches = [];
        if ($m) {
            foreach ($db->all("SELECT id FROM antennes WHERE is_active = 1 AND $cond", $p) as $an) {
                foreach ($this->cases()->coachCandidates((int) $an['id']) as $u) {
                    $coaches[$u['uuid']] = $u;
                }
            }
        }
        return $this->view('coaching/index', [
            'title' => 'Coaching parental', 'cases' => $this->cases()->cases($a), 'workshops' => $this->ws()->workshops($a), 'canManage' => $m,
            'children' => $m ? $this->cases()->childCandidates($a) : [], 'coaches' => array_values($coaches),
            'antennes' => $m ? $db->all("SELECT uuid, name FROM antennes WHERE is_active = 1 AND $cond ORDER BY name", $p) : [],
        ]);
    }

    public function openCase(Request $r): Response
    {
        try {
            $uuid = $this->cases()->open($this->actor($r), $r->str('child'), $r->str('coach'), $r->str('goal'), $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/coaching');
        }
        $this->flash('success', 'Accompagnement ouvert.');
        return $this->redirect("/coaching/cases/$uuid");
    }

    public function showCase(Request $r): Response
    {
        $a = $this->actor($r);
        $k = $this->cases()->case($a, $r->params['uuid'], true, $r);
        $open = $k['status'] === 'OUVERT';
        return $this->view('coaching/case', [
            'title' => 'Accompagnement — ' . $k['last_name'] . ' ' . $k['first_name'], 'k' => $k, 'notes' => $this->cases()->notes($k), 'kinds' => CoachingService::KINDS,
            'canNote' => $open && $a->can('coaching.coach') && (int) $k['coach_id'] === $a->id, 'canManage' => $open && $a->can('coaching.manage'),
            'canClose' => $open && ($a->can('coaching.manage') || (int) $k['coach_id'] === $a->id), 'canShare' => $a->can('coaching.share'),
            'coaches' => $open && $a->can('coaching.manage') ? $this->cases()->coachCandidates((int) $k['antenne_id']) : [],
        ]);
    }

    public function addNote(Request $r): Response
    {
        return $this->go(fn () => $this->cases()->addNote($this->actor($r), $r->params['uuid'], $r->str('note_date'), $r->str('kind'), $r->str('content'), $r), 'Note enregistrée.', '/coaching/cases/' . $r->params['uuid']);
    }

    public function reassign(Request $r): Response
    {
        return $this->go(fn () => $this->cases()->reassign($this->actor($r), $r->params['uuid'], $r->str('coach'), $r), 'Coach changé.', '/coaching/cases/' . $r->params['uuid']);
    }

    public function closeCase(Request $r): Response
    {
        return $this->go(fn () => $this->cases()->close($this->actor($r), $r->params['uuid'], $r), 'Accompagnement clos.', '/coaching/cases/' . $r->params['uuid']);
    }

    public function shareNote(Request $r): Response
    {
        $share = $r->str('share') === '1';
        $to = '/coaching';
        try {
            $to = '/coaching/cases/' . $this->cases()->shareNote($this->actor($r), $r->params['uuid'], $share, $r->str('reason'), $r);
            $this->flash('success', $share ? 'Note partagée aux parents.' : 'Partage retiré.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            $to = '/coaching/cases/' . $r->str('case');
        }
        return $this->redirect($to);
    }

    // ---------- formations parentales ----------

    public function createWorkshop(Request $r): Response
    {
        try {
            $uuid = $this->ws()->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/coaching');
        }
        $this->flash('success', 'Formation créée.');
        return $this->redirect("/coaching/workshops/$uuid");
    }

    public function showWorkshop(Request $r): Response
    {
        $a = $this->actor($r);
        $w = $this->ws()->workshop($a, $r->params['uuid']);
        $open = $w['status'] === 'PLANIFIE';
        $m = $a->can('coaching.manage');
        return $this->view('coaching/workshop', [
            'title' => 'Formation — ' . $w['title'], 'w' => $w, 'regs' => $this->ws()->registrations($w), 'attLabels' => CoachingWorkshopService::ATTENDANCE,
            'billing' => $a->can('billing.manage') && $open && (int) $w['fee'] > 0 ? $this->ws()->billingOptions($a, $w) : null,
            'guardians' => $m && $open ? $this->ws()->guardianCandidates($w) : [], 'canManage' => $m && $open,
            'canRecord' => $open && $w['workshop_date'] <= gmdate('Y-m-d') && ($m || ($a->can('coaching.coach') && (int) $w['trainer_id'] === $a->id)),
        ]);
    }

    public function bill(Request $r): Response
    {
        $to = '/coaching';
        try {
            $this->ws()->bill($this->actor($r), $r->params['uuid'], $r->str('service'), $r->str('payer'), $r);
            $this->flash('success', 'Brouillon de facture créé.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/coaching/workshops/' . $r->str('workshop'));
    }

    public function cancelWorkshop(Request $r): Response
    {
        return $this->go(fn () => $this->ws()->cancel($this->actor($r), $r->params['uuid'], $r), 'Formation annulée ; les parents inscrits sont prévenus.', '/coaching/workshops/' . $r->params['uuid']);
    }

    public function register(Request $r): Response
    {
        return $this->go(fn () => $this->ws()->register($this->actor($r), $r->params['uuid'], $r->str('guardian'), $r), 'Responsable inscrit.', '/coaching/workshops/' . $r->params['uuid']);
    }

    public function cancelRegistration(Request $r): Response
    {
        $to = '/coaching';
        try {
            $to = '/coaching/workshops/' . $this->ws()->cancelRegistration($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Inscription annulée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            $to = '/coaching/workshops/' . $r->str('workshop');
        }
        return $this->redirect($to);
    }

    public function attendance(Request $r): Response
    {
        return $this->go(fn () => $this->ws()->record($this->actor($r), $r->params['uuid'], (array) ($r->post['status'] ?? []), $r), 'Appel enregistré.', '/coaching/workshops/' . $r->params['uuid']);
    }
}
