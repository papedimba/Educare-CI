<?php
declare(strict_types=1);

namespace App\Controllers\Care;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;
use App\Services\BreakGlassService;
use App\Services\CareTeamService;
use App\Services\ClinicalAccess;
use App\Services\ClinicalService;
use App\Services\PpaService;

class CareController extends BaseController
{
    /** @return array{child:array<string,mixed>,mode:string} */
    protected function ctx(Request $r): array
    {
        return $this->c->get(ClinicalAccess::class)->enter($this->actor($r), $r->params['uuid']);
    }

    protected function err(ValidationException $e): string
    {
        return implode(' ', array_values($e->errors));
    }

    /** Synthèse périodique (mois / trimestre / année) d'un enfant, imprimable. */
    public function summary(Request $r): Response
    {
        $ctx = $this->ctx($r);
        $preset = in_array($r->str('preset'), ['week', 'month', 'quarter', 'year'], true) ? $r->str('preset') : 'month';
        $ref = $r->str('ref') !== '' ? $r->str('ref') : gmdate('Y-m-d');
        [$from, $to] = ClinicalService::periodBounds($preset, $ref);
        $data = $this->c->get(ClinicalService::class)->periodSummary($this->actor($r), $ctx, $from, $to, $r);
        return $this->view('care/summary', ['title' => 'Synthèse périodique', 'ch' => $ctx['child'], 'd' => $data, 'preset' => $preset, 'ref' => $ref, 'kinds' => ClinicalAccess::KIND_LABELS, 'canBilan' => $ctx['mode'] === ClinicalAccess::MODE_TEAM && $this->c->get(ClinicalAccess::class)->canWriteKind($this->actor($r), 'BILAN')]);
    }

    /** « Mes enfants » (équipe) ou, en supervision, l'ensemble du périmètre. */
    public function index(Request $r): Response
    {
        $actor = $this->actor($r);
        $mine = $actor->can('clinical.view') ? $this->c->get(CareTeamService::class)->childrenOf($actor) : [];
        $q = $r->str('q');
        $all = [];
        if ($actor->can('clinical.supervise')) {
            $all = $this->c->get(ChildRepository::class)->search($actor->scope, $q, '', 50, 0)['rows'];
        }
        return $this->view('care/index', ['title' => 'Suivi des enfants', 'mine' => $mine, 'all' => $all, 'q' => $q, 'canSupervise' => $actor->can('clinical.supervise')]);
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $access = $this->c->get(ClinicalAccess::class);
        $child = $this->c->get(ChildRepository::class)->findByUuidInScope($r->params['uuid'], $actor->scope) ?? throw HttpException::notFound();
        $mode = $access->modeFor($actor, $child);
        if ($mode === null) {
            if ($actor->can('clinical.breakglass')) { // seul le matricule est révélé, pour demander un accès exceptionnel motivé
                return $this->view('care/breakglass_form', ['title' => 'Accès restreint', 'matricule' => $child['matricule'], 'uuid' => $child['uuid']], 403);
            }
            throw HttpException::notFound();
        }
        $ctx = ['child' => $child, 'mode' => $mode];
        $clinical = $this->c->get(ClinicalService::class);
        $team = $this->c->get(CareTeamService::class);
        $manage = $actor->can('careteam.manage');
        $access->logAccess($actor, (int) $child['id'], 'care.view.' . $mode, null, $r->ip());
        $kinds = ClinicalAccess::KIND_LABELS;
        $writable = $mode === ClinicalAccess::MODE_TEAM ? array_keys(array_filter($kinds, fn ($l, $k) => $k !== 'MEDICAL' && $access->canWriteKind($actor, $k), ARRAY_FILTER_USE_BOTH)) : [];
        $ppa = in_array($mode, [ClinicalAccess::MODE_TEAM, ClinicalAccess::MODE_SUPERVISE], true) ? array_filter($this->c->get(PpaService::class)->versions($child), fn ($p) => $p['status'] === 'ACTIF') : [];
        return $this->view('care/show', [
            'title' => $child['first_name'] . ' ' . $child['last_name'], 'ch' => $child, 'mode' => $mode,
            'records' => $clinical->list($actor, $ctx, $r), 'kinds' => $kinds, 'writable' => $writable,
            'team' => $team->members((int) $child['id'], !$manage), 'candidates' => $manage ? $team->candidates($child) : [], 'teamRoles' => CareTeamService::ROLES, 'manage' => $manage,
            'activePpa' => array_values($ppa)[0] ?? null,
            'canMedical' => $actor->can('clinical.medical.view') && $access->canReadMedical($actor, $mode),
            'canMedicalWrite' => $mode === ClinicalAccess::MODE_TEAM && $actor->can('clinical.medical.write'),
            'visibilities' => ClinicalService::VISIBILITIES,
        ]);
    }

    public function timeline(Request $r): Response
    {
        $actor = $this->actor($r);
        $access = $this->c->get(ClinicalAccess::class);
        $child = $this->c->get(ChildRepository::class)->findByUuidInScope($r->params['uuid'], $actor->scope) ?? throw HttpException::notFound();
        $mode = $access->modeFor($actor, $child);
        if ($mode === null) {
            throw HttpException::notFound(); // pas de formulaire d'accès exceptionnel ici : on passe par la fiche
        }
        $access->logAccess($actor, (int) $child['id'], 'care.timeline.' . $mode, null, $r->ip());
        return $this->view('care/timeline', ['title' => 'Chronologie — ' . $child['first_name'] . ' ' . $child['last_name'], 'ch' => $child, 'events' => $this->c->get(\App\Services\FollowUpService::class)->timeline($actor, ['child' => $child, 'mode' => $mode], $r)]);
    }

    public function due(Request $r): Response
    {
        return $this->view('care/due', ['title' => 'Échéances de suivi', 'rows' => $this->c->get(\App\Services\FollowUpService::class)->due($this->actor($r))]);
    }

    public function addMember(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(CareTeamService::class)->add($this->actor($r), $uuid, $r->str('user'), $r->str('role'), $r);
            $this->flash('success', 'Professionnel ajouté à l\'équipe.');
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
        }
        return $this->redirect("/care/children/$uuid");
    }

    public function endMember(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(CareTeamService::class)->end($this->actor($r), $uuid, $r->params['item'], $r->str('reason'), $r);
            $this->flash('success', 'Affectation close (historique conservé).');
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
        }
        return $this->redirect("/care/children/$uuid");
    }

    public function breakGlass(Request $r): Response
    {
        $uuid = $r->params['uuid'];
        try {
            $this->c->get(BreakGlassService::class)->request($this->actor($r), $uuid, $r->str('reason'), $r);
            $this->flash('warning', 'Accès exceptionnel accordé pour 4 heures, en lecture seule. Il est journalisé et relu par la direction.');
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
        }
        return $this->redirect("/care/children/$uuid");
    }

    public function breakGlassIndex(Request $r): Response
    {
        return $this->view('care/breakglass_review', ['title' => 'Accès exceptionnels', 'rows' => $this->c->get(BreakGlassService::class)->recent($this->actor($r)), 'me' => $this->actor($r)->id]);
    }

    public function breakGlassReview(Request $r): Response
    {
        $this->c->get(BreakGlassService::class)->review($this->actor($r), $r->params['item'], $r);
        $this->flash('success', 'Accès exceptionnel marqué comme relu.');
        return $this->redirect('/care/breakglass');
    }
}
