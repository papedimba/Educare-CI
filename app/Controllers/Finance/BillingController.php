<?php
declare(strict_types=1);

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\AccountingService;
use App\Services\BillingService;
use App\Services\ReferenceService;

final class BillingController extends BaseController
{
    private function antennes(Request $r): array
    {
        return array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($this->actor($r)->scope), static fn ($a) => (int) $a['is_active'] === 1));
    }

    /** @param callable():mixed $fn */
    private function attempt(callable $fn, string $ok, string $back): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($back);
    }

    public function catalog(Request $r): Response
    {
        $svc = $this->c->get(BillingService::class);
        return $this->view('finance/catalog', [
            'title' => 'Catalogue et tarifs', 'services' => $svc->services(), 'tariffs' => $svc->tariffs($this->actor($r)), 'categories' => BillingService::CATEGORIES,
            'years' => $this->c->get(ReferenceService::class)->schoolYears(), 'antennes' => $this->antennes($r), 'validated' => $this->c->get(AccountingService::class)->referentialValidated(),
        ]);
    }

    public function createService(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(BillingService::class)->createService($this->actor($r), $r->post, $r), 'Service ajouté au catalogue.', '/finance/catalog');
    }

    public function setTariff(Request $r): Response
    {
        $p = $r->post;
        return $this->attempt(fn () => $this->c->get(BillingService::class)->setTariff($this->actor($r), (string) ($p['service'] ?? ''), (string) ($p['school_year'] ?? ''), (string) ($p['antenne'] ?? ''), (string) ($p['amount'] ?? ''), $r), 'Tarif enregistré (sans effet sur les factures déjà émises).', '/finance/catalog');
    }

    public function payers(Request $r): Response
    {
        return $this->view('finance/payers', ['title' => 'Payeurs', 'payers' => $this->c->get(BillingService::class)->payers($this->actor($r)), 'types' => BillingService::PAYER_TYPES, 'antennes' => $this->antennes($r)]);
    }

    public function createPayer(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(BillingService::class)->createPayer($this->actor($r), $r->post, $r), 'Payeur enregistré.', '/finance/payers');
    }

    public function index(Request $r): Response
    {
        $status = (string) ($r->query['status'] ?? '');
        $q = trim((string) ($r->query['q'] ?? ''));
        return $this->view('finance/invoices', ['title' => 'Factures', 'invoices' => $this->c->get(BillingService::class)->list($this->actor($r), $status, $q), 'status' => $status, 'q' => $q]);
    }

    public function create(Request $r): Response
    {
        $svc = $this->c->get(BillingService::class);
        $antennes = $this->antennes($r);
        $sel = null;
        foreach ($antennes as $a) {
            if ($a['uuid'] === (string) ($r->query['antenne'] ?? '')) {
                $sel = $a;
            }
        }
        $sel ??= $antennes[0] ?? null;
        return $this->view('finance/invoice_form', [
            'title' => 'Nouvelle facture', 'antennes' => $antennes, 'sel' => $sel, 'payers' => $sel ? $svc->payers($this->actor($r), (int) $sel['id']) : [], 'years' => $this->c->get(ReferenceService::class)->schoolYears(),
        ]);
    }

    public function store(Request $r): Response
    {
        try {
            $uuid = $this->c->get(BillingService::class)->createDraft($this->actor($r), $r->post, $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/finance/invoices/new');
        }
        return $this->redirect("/finance/invoices/$uuid");
    }

    public function show(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(BillingService::class);
        $i = $svc->show($actor, $r->params['uuid']);
        return $this->view('finance/invoice_show', [
            'title' => $i['number'] ?? 'Brouillon de facture', 'i' => $i, 'services' => $svc->services(), 'children' => $i['status'] === 'BROUILLON' ? $svc->childChoices($actor, (int) $i['antenne_id']) : [],
            'canManage' => $actor->can('billing.manage'), 'canCredit' => $actor->can('billing.credit'),
        ]);
    }

    public function addLine(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(BillingService::class)->addLine($this->actor($r), $u, $r->post, $r), 'Ligne ajoutée.', "/finance/invoices/$u");
    }

    public function removeLine(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(BillingService::class)->removeLine($this->actor($r), $u, (int) $r->params['item'], $r), 'Ligne retirée.', "/finance/invoices/$u");
    }

    public function issue(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(BillingService::class)->issue($this->actor($r), $u, $r), 'Facture émise et comptabilisée.', "/finance/invoices/$u");
    }

    public function cancel(Request $r): Response
    {
        $u = $r->params['uuid'];
        return $this->attempt(fn () => $this->c->get(BillingService::class)->cancelDraft($this->actor($r), $u, $r), 'Brouillon annulé.', '/finance/invoices');
    }

    public function credit(Request $r): Response
    {
        $u = $r->params['uuid'];
        try {
            $cn = $this->c->get(BillingService::class)->credit($this->actor($r), $u, $r->post, $r);
            $this->flash('success', 'Avoir émis.');
            return $this->redirect("/finance/invoices/$cn");
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect("/finance/invoices/$u");
        }
    }
}
