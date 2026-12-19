<?php
declare(strict_types=1);

namespace App\Controllers\Planning;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\AppointmentService;

final class AppointmentController extends BaseController
{
    public function index(Request $r): Response
    {
        $from = $r->str('from', gmdate('Y-m-d'));
        $to = $r->str('to', gmdate('Y-m-d', strtotime('+13 days')));
        $actor = $this->actor($r);
        return $this->view('planning/appointments', [
            'title' => 'Rendez-vous', 'rows' => $this->c->get(AppointmentService::class)->listBetween($actor, $from, $to), 'from' => $from, 'to' => $to,
            'kinds' => AppointmentService::KINDS, 'canCreate' => $actor->can('appointments.manage'),
        ]);
    }

    /** @param array<string,mixed> $in @return array<string,mixed> */
    private function formCtx(Request $r, array $in): array
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(AppointmentService::class);
        $antennes = array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1));
        $sel = null;
        foreach ($antennes as $a) {
            if ($a['uuid'] === ($in['antenne'] ?? '')) {
                $sel = $a;
            }
        }
        $sel ??= $antennes[0] ?? null;
        $rooms = $sel === null ? [] : $this->c->get(\App\Services\TherapyService::class)->rooms((int) $sel['id']);
        return [
            'antennes' => $antennes, 'sel' => $sel, 'rooms' => $rooms, 'kinds' => AppointmentService::KINDS, 'in' => $in,
            'staff' => $sel === null ? [] : $svc->staff((int) $sel['id']), 'children' => $sel === null ? [] : $svc->children($actor, (int) $sel['id']),
        ];
    }

    public function create(Request $r): Response
    {
        return $this->view('planning/appointment_form', $this->formCtx($r, $r->query) + ['title' => 'Nouveau rendez-vous', 'errors' => []]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(AppointmentService::class)->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('planning/appointment_form', $this->formCtx($r, $r->post) + ['title' => 'Nouveau rendez-vous', 'errors' => $e->errors], 422);
        }
        $this->flash('success', 'Rendez-vous planifié.');
        return $this->redirect("/planning/appointments/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $a = $this->c->get(AppointmentService::class)->find($actor, $r->params['uuid']);
        return $this->view('planning/appointment_show', [
            'title' => 'Rendez-vous', 'a' => $a, 'kinds' => AppointmentService::KINDS,
            'canCancel' => ((int) $a['organizer_id'] === $actor->id || $actor->can('appointments.manage')) && in_array($a['status'], ['CONFIRME', 'DEMANDE'], true),
        ]);
    }

    public function cancel(Request $r): Response
    {
        try {
            $this->c->get(AppointmentService::class)->cancel($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Rendez-vous annulé.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/planning/appointments/' . $r->params['uuid']);
    }
}
