<?php
declare(strict_types=1);

namespace App\Controllers\Planning;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\LeaveService;
use App\Services\TherapyService;

final class LeaveController extends BaseController
{
    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(LeaveService::class);
        return $this->view('planning/leaves', [
            'title' => 'Congés et absences', 'mine' => $svc->mine($actor), 'pending' => $actor->can('leaves.manage') ? $svc->pending($actor) : [],
            'kinds' => LeaveService::KINDS, 'statuses' => LeaveService::STATUSES, 'errors' => [], 'in' => [],
        ]);
    }

    public function store(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(LeaveService::class);
        try {
            $svc->request($actor, $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('planning/leaves', [
                'title' => 'Congés et absences', 'mine' => $svc->mine($actor), 'pending' => $actor->can('leaves.manage') ? $svc->pending($actor) : [],
                'kinds' => LeaveService::KINDS, 'statuses' => LeaveService::STATUSES, 'errors' => $e->errors, 'in' => $r->post,
            ], 422);
        }
        $this->flash('success', 'Demande enregistrée, en attente de décision.');
        return $this->redirect('/planning/leaves');
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(LeaveService::class);
        $l = $svc->find($actor, $r->params['uuid']);
        $replacers = [];
        if ($actor->can('leaves.manage') && $l['impacted'] !== []) {
            $ctx = $this->c->get(\App\Core\Database::class);
            $ant = $ctx->value('SELECT antenne_id FROM therapy_sessions WHERE uuid = ?', [$l['impacted'][0]['uuid']]);
            $replacers = $this->c->get(TherapyService::class)->therapists((int) $ant);
        }
        return $this->view('planning/leave_show', [
            'title' => 'Demande de congé', 'l' => $l, 'kinds' => LeaveService::KINDS, 'statuses' => LeaveService::STATUSES,
            'own' => (int) $l['user_id'] === $actor->id, 'canDecide' => $actor->can('leaves.manage') && (int) $l['user_id'] !== $actor->id && $l['status'] === 'DEMANDE',
            'canManage' => $actor->can('leaves.manage'), 'replacers' => $replacers, 'specialties' => TherapyService::SPECIALTIES,
        ]);
    }

    public function approve(Request $r): Response
    {
        return $this->decide($r, true, 'Congé approuvé.');
    }

    public function refuse(Request $r): Response
    {
        return $this->decide($r, false, 'Demande refusée.');
    }

    private function decide(Request $r, bool $approve, string $ok): Response
    {
        try {
            $this->c->get(LeaveService::class)->decide($this->actor($r), $r->params['uuid'], $approve, $r);
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/planning/leaves/' . $r->params['uuid']);
    }

    public function cancel(Request $r): Response
    {
        try {
            $this->c->get(LeaveService::class)->cancel($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Demande annulée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/planning/leaves');
    }
}
