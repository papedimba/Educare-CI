<?php
declare(strict_types=1);

namespace App\Controllers\Planning;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\ParentMeetingService;

final class ParentMeetingController extends BaseController
{
    /** @param array<string,string> $errors */
    public function index(Request $r, array $errors = [], int $status = 200): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(ParentMeetingService::class);
        return $this->view('planning/meetings', [
            'title' => 'Réunions des parents', 'rows' => $svc->list($actor), 'groups' => $svc->groups($actor), 'errors' => $errors, 'in' => $r->post,
            'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)),
        ], $status);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(ParentMeetingService::class)->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            return $this->index($r, $e->errors, 422);
        }
        $this->flash('success', 'Réunion planifiée : les familles concernées qui ont un compte sont prévenues.');
        return $this->redirect("/planning/meetings/$uuid");
    }

    public function show(Request $r): Response
    {
        return $this->view('planning/meeting_show', [
            'title' => 'Réunion des parents', 'm' => $this->c->get(ParentMeetingService::class)->show($this->actor($r), $r->params['uuid']), 'responses' => ParentMeetingService::RESPONSES,
        ]);
    }

    public function cancel(Request $r): Response
    {
        try {
            $this->c->get(ParentMeetingService::class)->cancel($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Réunion annulée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/planning/meetings/' . $r->params['uuid']);
    }
}
