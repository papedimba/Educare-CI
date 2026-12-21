<?php
declare(strict_types=1);

namespace App\Controllers\Support;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Support\SupportService;

/** Soutien scolaire. Contrôleur fin : permissions, périmètre et appartenance à l'atelier sont vérifiés dans le service. */
final class SupportController extends BaseController
{
    private function svc(): SupportService
    {
        return $this->c->get(SupportService::class);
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
        [$cond, $p] = $a->scope->sql('id');
        return $this->view('support/index', [
            'title' => 'Soutien scolaire', 'rows' => $this->svc()->groups($a), 'canManage' => $a->can('support.manage'),
            'antennes' => $a->can('support.manage') ? $this->c->get(Database::class)->all("SELECT uuid, name FROM antennes WHERE is_active = 1 AND $cond ORDER BY name", $p) : [],
            'years' => $a->can('support.manage') ? $this->svc()->years() : [],
        ]);
    }

    public function create(Request $r): Response
    {
        try {
            $uuid = $this->svc()->createGroup($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/support');
        }
        $this->flash('success', 'Atelier créé.');
        return $this->redirect("/support/groups/$uuid");
    }

    public function show(Request $r): Response
    {
        $a = $this->actor($r);
        $g = $this->svc()->group($a, $r->params['uuid']);
        $manage = $a->can('support.manage');
        $teach = $a->can('support.teach') && $g['status'] === 'ACTIF';
        return $this->view('support/group', [
            'title' => 'Atelier — ' . $g['name'], 'g' => $g, 'members' => $this->svc()->members($g), 'staff' => $this->svc()->staff($g), 'sessions' => $this->svc()->sessions($g), 'objectives' => $this->svc()->objectives($g),
            'staffCandidates' => $manage ? $this->svc()->staffCandidates($g) : [], 'childCandidates' => $manage ? $this->svc()->childCandidates($g) : [], 'objLabels' => SupportService::OBJECTIVES,
            'canManage' => $manage && $g['status'] === 'ACTIF', 'canTeach' => $teach, 'canShare' => $a->can('support.share'),
        ]);
    }

    public function close(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->closeGroup($this->actor($r), $r->params['uuid'], $r), 'Atelier clos.', '/support/groups/' . $r->params['uuid']);
    }

    public function assignStaff(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->assignStaff($this->actor($r), $r->params['uuid'], $r->str('user'), $r), 'Intervenant ajouté.', '/support/groups/' . $r->params['uuid']);
    }

    public function addMember(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->addMember($this->actor($r), $r->params['uuid'], $r->str('child'), $r), 'Enfant ajouté à l\'atelier.', '/support/groups/' . $r->params['uuid']);
    }

    public function endMember(Request $r): Response
    {
        $to = '/support';
        try {
            $g = $this->svc()->endMember($this->actor($r), $r->params['uuid'], $r);
            $to = "/support/groups/$g";
            $this->flash('success', 'Sortie enregistrée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    public function addSession(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->addSession($this->actor($r), $r->params['uuid'], $r->post, $r), 'Séance planifiée.', '/support/groups/' . $r->params['uuid']);
    }

    public function sessionSheet(Request $r): Response
    {
        $a = $this->actor($r);
        $s = $this->svc()->session($a, $r->params['uuid']);
        return $this->view('support/session', ['title' => 'Séance du ' . fr_day($s['session_date']), 's' => $s, 'rows' => $this->svc()->sheet($s), 'labels' => SupportService::ATTENDANCE, 'canTeach' => $a->can('support.teach') && $s['group_status'] === 'ACTIF']);
    }

    public function attendance(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->record($this->actor($r), $r->params['uuid'], (array) ($r->post['status'] ?? []), $r), 'Appel enregistré.', '/support/sessions/' . $r->params['uuid']);
    }

    public function cancelSession(Request $r): Response
    {
        $to = '/support';
        try {
            $to = '/support/groups/' . $this->svc()->cancelSession($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Séance annulée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            $to = '/support/sessions/' . $r->params['uuid'];
        }
        return $this->redirect($to);
    }

    public function addObjective(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->addObjective($this->actor($r), $r->params['uuid'], $r->str('child'), $r->str('text'), $r), 'Objectif ajouté.', '/support/groups/' . $r->params['uuid']);
    }

    public function objectiveStatus(Request $r): Response
    {
        return $this->backTo($r, fn () => $this->svc()->setObjectiveStatus($this->actor($r), $r->params['uuid'], $r->str('status'), $r), 'Objectif mis à jour.');
    }

    public function shareObjective(Request $r): Response
    {
        $share = $r->str('share') === '1';
        return $this->backTo($r, fn () => $this->svc()->shareObjective($this->actor($r), $r->params['uuid'], $share, $r->str('reason'), $r), $share ? 'Objectif partagé aux parents.' : 'Partage retiré.');
    }

    private function backTo(Request $r, callable $fn, string $ok): Response
    {
        $to = '/support';
        try {
            $to = '/support/groups/' . $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            $to = '/support/groups/' . $r->str('group');
        }
        return $this->redirect($to);
    }
}
