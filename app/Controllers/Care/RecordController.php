<?php
declare(strict_types=1);

namespace App\Controllers\Care;

use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\ClinicalAccess;
use App\Services\ClinicalService;

final class RecordController extends CareController
{
    private function formData(string $kind): array
    {
        return ['kind' => $kind, 'kinds' => ClinicalAccess::KIND_LABELS, 'abc' => ClinicalService::ABC_FIELDS, 'seanceFields' => ClinicalService::SEANCE_FIELDS];
    }

    /** @return array<string,mixed> modèles disponibles + grille choisie (évaluations) */
    private function templateCtx(string $kind, string $selected, ?array $snapshot = null): array
    {
        $svc = $this->c->get(\App\Services\AssessmentTemplateService::class);
        if ($kind !== 'EVALUATION') {
            return ['templates' => [], 'tpl' => null];
        }
        $tpl = $snapshot;
        if ($tpl === null && $selected !== '') {
            try {
                $tpl = $svc->findActive($selected);
            } catch (ValidationException) {
                $tpl = null;
            }
        }
        return ['templates' => $svc->active(), 'tpl' => $tpl];
    }

    public function create(Request $r): Response
    {
        $actor = $this->actor($r);
        $child = $this->c->get(ClinicalAccess::class)->enterAsTeam($actor, $r->params['uuid']);
        $kind = $r->str('kind', 'OBSERVATION');
        if (!isset(ClinicalAccess::KIND_LABELS[$kind]) || $kind === 'MEDICAL' && !$actor->can('clinical.medical.write') || !$this->c->get(ClinicalAccess::class)->canWriteKind($actor, $kind)) {
            throw HttpException::forbidden();
        }
        $sessions = $kind === 'SEANCE' ? $this->mySessions((int) $child['id'], $actor->id) : [];
        return $this->view('care/record_form', $this->formData($kind) + $this->templateCtx($kind, $r->str('template')) + ['title' => ClinicalAccess::KIND_LABELS[$kind], 'ch' => $child, 'rec' => ['session' => $r->str('session'), 'period_start' => $r->str('period_start'), 'period_end' => $r->str('period_end')], 'errors' => [], 'action' => '/care/children/' . $child['uuid'] . '/records', 'isNew' => true, 'sessions' => $sessions]);
    }

    /** @return list<array<string,mixed>> */
    private function mySessions(int $childId, int $userId): array
    {
        return $this->c->get(\App\Core\Database::class)->all(
            "SELECT s.uuid, s.starts_at, s.specialty FROM therapy_sessions s JOIN session_participants p ON p.session_id = s.id
             WHERE p.child_id = ? AND s.therapist_id = ? AND s.status <> 'ANNULEE' ORDER BY s.starts_at DESC LIMIT 50",
            [$childId, $userId]
        );
    }

    public function store(Request $r): Response
    {
        $actor = $this->actor($r);
        $child = $this->c->get(ClinicalAccess::class)->enterAsTeam($actor, $r->params['uuid']);
        $kind = $r->str('kind');
        try {
            $uuid = $this->c->get(ClinicalService::class)->create($actor, $child, $kind, $r->post, $r);
        } catch (ValidationException $e) {
            $k = isset(ClinicalAccess::KIND_LABELS[$kind]) ? $kind : 'OBSERVATION';
            return $this->view('care/record_form', $this->formData($k) + $this->templateCtx($k, $r->str('template')) + ['title' => ClinicalAccess::KIND_LABELS[$k], 'ch' => $child, 'rec' => $r->post, 'errors' => $e->errors, 'action' => '/care/children/' . $child['uuid'] . '/records', 'isNew' => true, 'sessions' => $k === 'SEANCE' ? $this->mySessions((int) $child['id'], $actor->id) : []], 422);
        }
        $this->flash('success', 'Écrit enregistré.');
        return $this->redirect('/care/children/' . $child['uuid'] . ($kind === 'MEDICAL' ? '' : "/records/$uuid"));
    }

    public function show(Request $r): Response
    {
        $ctx = $this->ctx($r);
        try {
            $rec = $this->c->get(ClinicalService::class)->show($this->actor($r), $ctx, $r->params['item'], $r->str('purpose') ?: null, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
            return $this->redirect('/care/children/' . $ctx['child']['uuid']);
        }
        $actor = $this->actor($r);
        return $this->view('care/record_show', [
            'title' => ClinicalAccess::KIND_LABELS[$rec['kind']], 'ch' => $ctx['child'], 'rec' => $rec, 'kinds' => ClinicalAccess::KIND_LABELS, 'abc' => ClinicalService::ABC_FIELDS,
            'mine' => (int) $rec['author_id'] === $actor->id && $ctx['mode'] === ClinicalAccess::MODE_TEAM, 'canShare' => $actor->can('clinical.share') && $rec['kind'] !== 'MEDICAL',
            'canReview' => $actor->can('clinical.review') && $rec['status'] === 'SOUMIS' && (int) $rec['author_id'] !== $actor->id,
            'seanceFields' => ClinicalService::SEANCE_FIELDS,
        ]);
    }

    public function edit(Request $r): Response
    {
        $actor = $this->actor($r);
        $child = $this->c->get(ClinicalAccess::class)->enterAsTeam($actor, $r->params['uuid']);
        $ctx = ['child' => $child, 'mode' => ClinicalAccess::MODE_TEAM];
        $rec = $this->c->get(ClinicalService::class)->show($actor, $ctx, $r->params['item'], $r->str('purpose') ?: 'modification de son brouillon', $r);
        if ((int) $rec['author_id'] !== $actor->id || $rec['status'] !== 'BROUILLON') {
            throw HttpException::forbidden();
        }
        $flat = $rec['content'] + ['visibility' => $rec['visibility'], 'occurred_at' => \App\Core\Time::localInput($rec['occurred_at'])];
        return $this->view('care/record_form', $this->formData($rec['kind']) + $this->templateCtx($rec['kind'], '', $rec['content']['template'] ?? null) + ['title' => 'Modifier : ' . ClinicalAccess::KIND_LABELS[$rec['kind']], 'ch' => $child, 'rec' => $flat, 'errors' => [], 'action' => '/care/children/' . $child['uuid'] . '/records/' . $rec['uuid'], 'isNew' => false, 'sessions' => []]);
    }

    public function update(Request $r): Response
    {
        $actor = $this->actor($r);
        $child = $this->c->get(ClinicalAccess::class)->enterAsTeam($actor, $r->params['uuid']);
        try {
            $this->c->get(ClinicalService::class)->update($actor, $child, $r->params['item'], $r->post, $r);
            $this->flash('success', 'Brouillon mis à jour.');
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
        }
        return $this->redirect('/care/children/' . $child['uuid'] . '/records/' . $r->params['item']);
    }

    private function act(Request $r, callable $fn, string $ok, ?string $after = null): Response
    {
        $actor = $this->actor($r);
        $child = $this->c->get(ClinicalAccess::class)->enterAsTeam($actor, $r->params['uuid']);
        $back = '/care/children/' . $child['uuid'] . '/records/' . $r->params['item'];
        try {
            $fn($actor, $child);
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
            return $this->redirect($back);
        }
        return $this->redirect($after !== null ? '/care/children/' . $child['uuid'] : $back);
    }

    public function submitRecord(Request $r): Response
    {
        return $this->act($r, function ($a, $c) use ($r): void {
            $rec = $this->c->get(ClinicalService::class)->submit($a, $c, $r->params['item'], $r);
            $this->c->get(\App\Services\Portal\NotificationService::class)->notifyPermissionHolders(
                'clinical.review', (int) $c['current_antenne_id'], 'Écrit à relire', 'Un compte rendu attend votre relecture.', '/care/review', (int) $a->id
            );
        }, 'Soumis à relecture : vous serez notifié(e) de la décision.');
    }

    public function review(Request $r): Response
    {
        $actor = $this->actor($r);
        $ctx = $this->ctx($r);
        $back = '/care/children/' . $ctx['child']['uuid'] . '/records/' . $r->params['item'];
        $approve = $r->str('decision') === 'approve';
        try {
            $rec = $this->c->get(ClinicalService::class)->review($actor, $ctx, $r->params['item'], $approve, $r->str('reason'), $r);
            $this->c->get(\App\Services\Portal\NotificationService::class)->notifyUser(
                (int) $rec['author_id'], $approve ? 'Compte rendu validé' : 'Compte rendu renvoyé', $approve ? 'Votre compte rendu a été validé.' : 'Votre compte rendu a été renvoyé avec un motif : corrigez-le puis soumettez-le à nouveau.',
                '/care/children/' . $ctx['child']['uuid'] . '/records/' . $rec['uuid']
            );
            $this->flash('success', $approve ? 'Compte rendu validé.' : 'Compte rendu renvoyé à son auteur.');
            return $this->redirect($approve ? $back : '/care/review');
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
            return $this->redirect($back);
        }
    }

    public function queue(Request $r): Response
    {
        return $this->view('care/review_queue', ['title' => 'Écrits à relire', 'rows' => $this->c->get(ClinicalService::class)->reviewQueue($this->actor($r), $r), 'kinds' => ClinicalAccess::KIND_LABELS]);
    }

    public function validateRecord(Request $r): Response
    {
        return $this->act($r, fn ($a, $c) => $this->c->get(ClinicalService::class)->validate($a, $c, $r->params['item'], $r), 'Écrit validé : il n\'est plus modifiable (addendum possible).');
    }

    public function delete(Request $r): Response
    {
        return $this->act($r, fn ($a, $c) => $this->c->get(ClinicalService::class)->deleteDraft($a, $c, $r->params['item'], $r), 'Brouillon supprimé.', 'hub');
    }

    public function addendum(Request $r): Response
    {
        return $this->act($r, fn ($a, $c) => $this->c->get(ClinicalService::class)->addAddendum($a, $c, $r->params['item'], $r->str('text'), $r), 'Addendum ajouté.');
    }

    public function share(Request $r): Response
    {
        $share = $r->str('share') === '1';
        return $this->act($r, function ($a, $c) use ($r, $share): void {
            $this->c->get(ClinicalService::class)->setParentSharing($a, $c, $r->params['item'], $share, $r->str('reason'), $r);
            if ($share) { // notification générique : jamais le contenu
                $this->c->get(\App\Services\Portal\NotificationService::class)->notifyGuardiansOfChild((int) $c['id'], 'Nouveau suivi partagé', 'L\'établissement a partagé un nouveau suivi dans votre espace parent.', '/portal/children/' . $c['uuid'] . '/followups', 'portal.followups.view');
            }
        }, $share ? 'Écrit partagé aux parents (acte journalisé).' : 'Partage retiré.');
    }

    /** Dossier médical : motif obligatoire (POST pour qu'il ne reste ni dans l'URL ni dans l'historique du navigateur). */
    public function medical(Request $r): Response
    {
        $ctx = $this->ctx($r);
        try {
            $rows = $this->c->get(ClinicalService::class)->medicalList($this->actor($r), $ctx, $r->str('purpose'), $r);
        } catch (ValidationException $e) {
            $this->flash('danger', $this->err($e));
            return $this->redirect('/care/children/' . $ctx['child']['uuid']);
        }
        return $this->view('care/medical', ['title' => 'Données médicales', 'ch' => $ctx['child'], 'rows' => $rows, 'mode' => $ctx['mode'], 'canWrite' => $ctx['mode'] === ClinicalAccess::MODE_TEAM && $this->actor($r)->can('clinical.medical.write'), 'me' => $this->actor($r)->id]);
    }
}
