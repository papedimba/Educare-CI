<?php
declare(strict_types=1);

namespace App\Controllers\Care;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\TherapyService;

final class SessionController extends BaseController
{
    public function index(Request $r): Response
    {
        $from = $r->str('from', gmdate('Y-m-d'));
        $to = $r->str('to', gmdate('Y-m-d', strtotime('+6 days')));
        $actor = $this->actor($r);
        return $this->view('care/sessions', [
            'title' => 'Planning des séances', 'rows' => $this->c->get(TherapyService::class)->listBetween($actor, $from, $to), 'from' => $from, 'to' => $to,
            'specialties' => TherapyService::SPECIALTIES, 'canSchedule' => $actor->can('sessions.schedule') || $actor->can('sessions.manage'),
        ]);
    }

    /** @return array<string,mixed> */
    private function formCtx(Request $r, array $in): array
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(TherapyService::class);
        $antennes = array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1));
        $sel = null;
        foreach ($antennes as $a) {
            if ($a['uuid'] === ($in['antenne'] ?? '')) {
                $sel = $a;
            }
        }
        $sel ??= $antennes[0] ?? null;
        $therapists = $sel === null ? [] : ($actor->can('sessions.manage') ? $svc->therapists((int) $sel['id']) : []);
        $tUuid = (string) ($in['therapist'] ?? '');
        $tId = $actor->id;
        if ($tUuid !== '' && $actor->can('sessions.manage')) {
            $tId = (int) ($this->c->get(Database::class)->value('SELECT id FROM users WHERE uuid = ?', [$tUuid]) ?: 0);
        }
        return [
            'antennes' => $antennes, 'sel' => $sel, 'therapists' => $therapists, 'manage' => $actor->can('sessions.manage'),
            'rooms' => $sel === null ? [] : $svc->rooms((int) $sel['id']), 'teamChildren' => $sel === null ? [] : $svc->teamChildren($tId, (int) $sel['id']),
            'specialties' => TherapyService::SPECIALTIES, 'in' => $in,
        ];
    }

    public function create(Request $r): Response
    {
        return $this->view('care/session_form', $this->formCtx($r, $r->query) + ['title' => 'Planifier une séance', 'errors' => []]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(TherapyService::class)->schedule($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('care/session_form', $this->formCtx($r, $r->post) + ['title' => 'Planifier une séance', 'errors' => $e->errors], 422);
        }
        $this->flash('success', 'Séance planifiée.');
        return $this->redirect("/care/sessions/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $s = $this->c->get(TherapyService::class)->find($actor, $r->params['uuid']);
        return $this->view('care/session_show', [
            'title' => 'Séance du ' . \App\Core\Time::local($s['starts_at']), 's' => $s, 'specialties' => TherapyService::SPECIALTIES,
            'canAct' => $actor->can('sessions.manage') || (int) $s['therapist_id'] === $actor->id, 'isTherapist' => (int) $s['therapist_id'] === $actor->id,
            'now' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function cancel(Request $r): Response
    {
        return $this->run($r, fn () => $this->c->get(TherapyService::class)->cancel($this->actor($r), $r->params['uuid'], $r), 'Séance annulée.');
    }

    public function complete(Request $r): Response
    {
        $att = is_array($r->post['attendance'] ?? null) ? $r->post['attendance'] : [];
        return $this->run($r, fn () => $this->c->get(TherapyService::class)->complete($this->actor($r), $r->params['uuid'], $att, $r), 'Séance clôturée. Rédigez le compte rendu depuis le dossier de chaque enfant.');
    }

    public function replace(Request $r): Response
    {
        return $this->run($r, fn () => $this->c->get(TherapyService::class)->replace($this->actor($r), $r->params['uuid'], $r->str('therapist'), $r->str('reason'), $r), 'Séance réaffectée.');
    }

    private function run(Request $r, callable $fn, string $ok): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/care/sessions/' . $r->params['uuid']);
    }
}
