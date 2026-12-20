<?php
declare(strict_types=1);

namespace App\Controllers\Boarding;

use App\Controllers\BaseController;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\Boarding\BoardingActivityService;
use App\Services\Boarding\BoardingBillingService;
use App\Services\Boarding\BoardingReportService;
use App\Services\Boarding\BoardingStaffService;

/** Internat, compléments : rapports aux parents, personnel, activités, facturation. Contrôleur fin : règles dans les services. */
final class BoardingExtrasController extends BaseController
{
    private function reports(): BoardingReportService
    {
        return $this->c->get(BoardingReportService::class);
    }

    /** @return list<array<string,mixed>> */
    private function antennes(Actor $a): array
    {
        [$cond, $p] = $a->scope->sql('id');
        return $this->c->get(Database::class)->all("SELECT uuid, name FROM antennes WHERE is_active = 1 AND $cond ORDER BY name", $p);
    }

    private function date(Request $r, string $key, string $default): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $r->str($key)) === 1 ? $r->str($key) : $default;
    }

    // ---------- rapports ----------

    public function reportList(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('boarding/reports', ['title' => 'Rapports d\'internat', 'rows' => $this->reports()->list($a), 'statuses' => BoardingReportService::STATUSES]);
    }

    public function reportNew(Request $r): Response
    {
        return $this->view('boarding/report_form', ['title' => 'Nouveau rapport d\'internat', 'action' => '/boarding/admissions/' . $r->params['uuid'] . '/reports', 'fields' => BoardingReportService::FIELDS, 'errors' => [], 'in' => $this->reports()->defaultPeriod($this->actor($r), $r->params['uuid'])]);
    }

    public function reportCreate(Request $r): Response
    {
        try {
            $uuid = $this->reports()->create($this->actor($r), $r->params['uuid'], $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('boarding/report_form', ['title' => 'Nouveau rapport d\'internat', 'action' => '/boarding/admissions/' . $r->params['uuid'] . '/reports', 'fields' => BoardingReportService::FIELDS, 'errors' => $e->errors, 'in' => $r->post], 422);
        }
        $this->flash('success', 'Brouillon enregistré.');
        return $this->redirect("/boarding/reports/$uuid");
    }

    private function reportView(Request $r, array $errors = [], int $status = 200): Response
    {
        $a = $this->actor($r);
        $rep = $this->reports()->find($a, $r->params['uuid']);
        $mine = (int) $rep['author_id'] === $a->id;
        return $this->view('boarding/report', [
            'title' => 'Rapport d\'internat', 'r' => $rep, 'fields' => BoardingReportService::FIELDS, 'statuses' => BoardingReportService::STATUSES, 'errors' => $errors, 'in' => $r->post,
            'canEdit' => $mine && $rep['status'] === 'BROUILLON' && $a->can('boarding.report'), 'canReview' => !$mine && $a->can('boarding.review'),
        ], $status);
    }

    public function reportShow(Request $r): Response
    {
        return $this->reportView($r);
    }

    public function reportUpdate(Request $r): Response
    {
        try {
            $this->reports()->update($this->actor($r), $r->params['uuid'], $r->post, $r);
        } catch (ValidationException $e) {
            return $this->reportView($r, $e->errors, 422);
        }
        $this->flash('success', 'Brouillon mis à jour.');
        return $this->redirect('/boarding/reports/' . $r->params['uuid']);
    }

    public function reportSubmit(Request $r): Response
    {
        return $this->act($r, fn () => $this->reports()->submit($this->actor($r), $r->params['uuid'], $r), 'Rapport soumis à relecture.');
    }

    public function reportReview(Request $r): Response
    {
        $approve = $r->str('decision') === 'approve';
        return $this->act($r, fn () => $this->reports()->review($this->actor($r), $r->params['uuid'], $approve, $r->str('reason'), $r), $approve ? 'Rapport validé.' : 'Rapport renvoyé à son auteur.');
    }

    public function reportPublish(Request $r): Response
    {
        $publish = $r->str('publish') === '1';
        return $this->act($r, fn () => $this->reports()->publish($this->actor($r), $r->params['uuid'], $publish, $r->str('reason'), $r), $publish ? 'Rapport publié aux parents.' : 'Publication retirée.');
    }

    private function act(Request $r, callable $fn, string $ok): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/boarding/reports/' . $r->params['uuid']);
    }

    // ---------- personnel ----------

    public function staff(Request $r): Response
    {
        $a = $this->actor($r);
        $from = $this->date($r, 'from', gmdate('Y-m-d', strtotime('monday this week')));
        $to = gmdate('Y-m-d', strtotime($from . ' +13 days'));
        $svc = $this->c->get(BoardingStaffService::class);
        return $this->view('boarding/staff', ['title' => 'Personnel d\'internat', 'from' => $from, 'to' => $to, 'rows' => $svc->shifts($a, $from, $to), 'candidates' => $svc->candidates($a), 'types' => BoardingStaffService::TYPES, 'statuses' => BoardingStaffService::STATUSES, 'today' => gmdate('Y-m-d')]);
    }

    public function staffAssign(Request $r): Response
    {
        return $this->flashed($r, fn () => $this->c->get(BoardingStaffService::class)->assign($this->actor($r), $r->post, $r), 'Poste planifié.', '/boarding/staff?from=' . rawurlencode($this->date($r, 'from', gmdate('Y-m-d'))));
    }

    public function staffStatus(Request $r): Response
    {
        return $this->flashed($r, fn () => $this->c->get(BoardingStaffService::class)->setStatus($this->actor($r), $r->params['uuid'], $r->str('status'), $r), 'Pointage enregistré.', '/boarding/staff?from=' . rawurlencode($this->date($r, 'from', gmdate('Y-m-d'))));
    }

    public function staffRemove(Request $r): Response
    {
        return $this->flashed($r, fn () => $this->c->get(BoardingStaffService::class)->remove($this->actor($r), $r->params['uuid'], $r), 'Poste retiré.', '/boarding/staff?from=' . rawurlencode($this->date($r, 'from', gmdate('Y-m-d'))));
    }

    // ---------- activités ----------

    public function activities(Request $r): Response
    {
        $a = $this->actor($r);
        $from = $this->date($r, 'from', gmdate('Y-m-d'));
        $svc = $this->c->get(BoardingActivityService::class);
        return $this->view('boarding/activities', ['title' => 'Activités de l\'internat', 'from' => $from, 'rows' => $svc->list($a, $from, gmdate('Y-m-d', strtotime($from . ' +13 days'))), 'antennes' => $this->antennes($a), 'canManage' => $a->can('boarding.manage')]);
    }

    public function activityCreate(Request $r): Response
    {
        return $this->flashed($r, fn () => $this->c->get(BoardingActivityService::class)->create($this->actor($r), $r->post, $r), 'Activité planifiée.', '/boarding/activities?from=' . rawurlencode($this->date($r, 'activity_date', gmdate('Y-m-d'))));
    }

    public function activityCancel(Request $r): Response
    {
        return $this->flashed($r, fn () => $this->c->get(BoardingActivityService::class)->cancel($this->actor($r), $r->params['uuid'], $r), 'Activité annulée.', '/boarding/activities');
    }

    // ---------- facturation ----------

    public function billing(Request $r): Response
    {
        $a = $this->actor($r);
        $svc = $this->c->get(BoardingBillingService::class);
        return $this->view('finance/boarding_billing', ['title' => 'Facturation de l\'internat', 'rows' => $svc->rows($a), 'options' => $svc->options($a), 'modes' => BoardingBillingService::MODES, 'antennes' => $this->antennes($a), 'period' => gmdate('Y-m', strtotime('first day of last month'))]);
    }

    public function billingConfigure(Request $r): Response
    {
        return $this->flashed($r, fn () => $this->c->get(BoardingBillingService::class)->configure($this->actor($r), $r->post, $r), 'Paramètres de facturation enregistrés.', '/finance/boarding');
    }

    public function billingGenerate(Request $r): Response
    {
        try {
            $res = $this->c->get(BoardingBillingService::class)->generate($this->actor($r), $r->str('antenne'), $r->str('period'), $r);
            $this->flash('success', $res['lines'] . ' ligne(s) ajoutée(s) à ' . $res['drafts'] . ' nouveau(x) brouillon(s) de facture.' . ($res['skipped'] !== [] ? ' Ignorés : ' . implode(' ; ', $res['skipped']) . '.' : ''));
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/finance/boarding');
    }

    private function flashed(Request $r, callable $fn, string $ok, string $to): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }
}
