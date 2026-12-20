<?php
declare(strict_types=1);

namespace App\Controllers\Leisure;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Leisure\LeisureService;

/** Loisirs. Contrôleur fin : permissions, périmètre et affectation sont vérifiés dans le service. */
final class LeisureController extends BaseController
{
    private function svc(): LeisureService
    {
        return $this->c->get(LeisureService::class);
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
        $m = $a->can('leisure.manage');
        return $this->view('leisure/index', [
            'title' => 'Loisirs', 'rows' => $this->svc()->events($a), 'canManage' => $m, 'kinds' => LeisureService::KINDS,
            'antennes' => $m ? $this->c->get(Database::class)->all("SELECT uuid, name FROM antennes WHERE is_active = 1 AND $cond ORDER BY name", $p) : [],
        ]);
    }

    public function create(Request $r): Response
    {
        try {
            $uuid = $this->svc()->create($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/leisure');
        }
        $this->flash('success', 'Événement créé.');
        return $this->redirect("/leisure/events/$uuid");
    }

    public function show(Request $r): Response
    {
        $a = $this->actor($r);
        $ev = $this->svc()->event($a, $r->params['uuid']);
        $m = $a->can('leisure.manage');
        $regs = $this->svc()->registrations($ev);
        $open = $ev['status'] === 'PLANIFIE';
        return $this->view('leisure/event', [
            'title' => 'Événement — ' . $ev['title'], 'ev' => $ev, 'staff' => $this->svc()->staff($ev), 'regs' => $regs, 'kinds' => LeisureService::KINDS,
            'authLabels' => LeisureService::AUTH, 'attLabels' => LeisureService::ATTENDANCE,
            'staffCandidates' => $m && $open ? $this->svc()->staffCandidates($ev) : [], 'childCandidates' => $m && $open ? $this->svc()->childCandidates($ev) : [],
            'guardians' => $m && $open ? $this->svc()->guardiansByChild($regs) : [],
            'billing' => $a->can('billing.manage') && $open ? $this->svc()->billingOptions($a, $ev) : null,
            'canManage' => $m && $open, 'canAnimate' => $a->can('leisure.animate') && $open && $ev['event_date'] <= gmdate('Y-m-d'),
        ]);
    }

    public function cancel(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->cancel($this->actor($r), $r->params['uuid'], $r), 'Événement annulé ; les parents sont prévenus.', '/leisure/events/' . $r->params['uuid']);
    }

    public function assignStaff(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->assignStaff($this->actor($r), $r->params['uuid'], $r->str('user'), $r), 'Encadrant ajouté.', '/leisure/events/' . $r->params['uuid']);
    }

    public function register(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->register($this->actor($r), $r->params['uuid'], $r->str('child'), $r), 'Enfant inscrit ; les parents sont prévenus.', '/leisure/events/' . $r->params['uuid']);
    }

    public function cancelRegistration(Request $r): Response
    {
        return $this->back($r, fn () => $this->svc()->cancelRegistration($this->actor($r), $r->params['uuid'], $r), 'Inscription annulée.');
    }

    public function authorize(Request $r): Response
    {
        return $this->back($r, fn () => $this->svc()->authorize($this->actor($r), $r->params['uuid'], $r->str('decision'), $r->str('guardian'), $r), 'Autorisation consignée.');
    }

    public function bill(Request $r): Response
    {
        $inv = null;
        $resp = $this->back($r, function () use ($r, &$inv): string {
            $inv = $this->svc()->bill($this->actor($r), $r->params['uuid'], $r->str('service'), $r->str('payer'), $r);
            return $r->str('event');
        }, 'Brouillon de facture créé.');
        return $resp;
    }

    public function attendance(Request $r): Response
    {
        return $this->go(fn () => $this->svc()->record($this->actor($r), $r->params['uuid'], (array) ($r->post['status'] ?? []), $r), 'Appel enregistré.', '/leisure/events/' . $r->params['uuid']);
    }

    private function back(Request $r, callable $fn, string $ok): Response
    {
        $to = '/leisure';
        try {
            $to = '/leisure/events/' . $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            $to = '/leisure/events/' . $r->str('event');
        }
        return $this->redirect($to);
    }
}
