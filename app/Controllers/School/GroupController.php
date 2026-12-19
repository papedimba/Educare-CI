<?php
declare(strict_types=1);

namespace App\Controllers\School;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\TimetableService;

final class GroupController extends BaseController
{
    private function svc(): TimetableService
    {
        return $this->c->get(TimetableService::class);
    }

    public function index(Request $r): Response
    {
        return $this->view('school/groups', ['title' => 'Classes et groupes', 'groups' => $this->svc()->groups($this->actor($r))]);
    }

    /** @param array<string,mixed> $extra */
    private function page(Request $r, array $extra = [], int $status = 200): Response
    {
        $actor = $this->actor($r);
        $g = $this->svc()->group($actor, $r->params['uuid']);
        return $this->view('school/group', [
            'title' => $g['name'] . ' — ' . $g['year_label'], 'g' => $g, 'slots' => $this->svc()->slots($g), 'staff' => $this->svc()->staff($g),
            'assignable' => $actor->can('timetable.manage') ? $this->svc()->assignable($g) : [], 'rooms' => $actor->can('timetable.manage') ? $this->svc()->rooms($g) : [],
            'weekdays' => TimetableService::WEEKDAYS, 'canManage' => $actor->can('timetable.manage'), 'errors' => [], 'in' => [],
            'canGrades' => $actor->can('school.view') || $actor->can('school.grade') || $actor->can('school.read_all') || $actor->can('school.grade_all'),
        ] + $extra, $status);
    }

    public function show(Request $r): Response
    {
        return $this->page($r);
    }

    public function addSlot(Request $r): Response
    {
        try {
            $this->svc()->addSlot($this->actor($r), $r->params['uuid'], $r->post, $r);
        } catch (ValidationException $e) {
            return $this->page($r, ['errors' => $e->errors, 'in' => $r->post], 422);
        }
        $this->flash('success', 'Créneau ajouté.');
        return $this->redirect('/school/groups/' . $r->params['uuid']);
    }

    public function deleteSlot(Request $r): Response
    {
        $g = $this->svc()->deleteSlot($this->actor($r), $r->params['uuid'], $r);
        $this->flash('success', 'Créneau supprimé.');
        return $this->redirect("/school/groups/$g");
    }

    public function assign(Request $r): Response
    {
        try {
            $this->svc()->assign($this->actor($r), $r->params['uuid'], $r->str('staff'), $r);
            $this->flash('success', 'Personnel affecté à la classe.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/school/groups/' . $r->params['uuid']);
    }

    public function unassign(Request $r): Response
    {
        $this->svc()->unassign($this->actor($r), $r->params['uuid'], $r->params['item'], $r);
        $this->flash('success', 'Affectation retirée.');
        return $this->redirect('/school/groups/' . $r->params['uuid']);
    }
}
