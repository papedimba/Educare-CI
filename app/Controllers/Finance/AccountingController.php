<?php
declare(strict_types=1);

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Core\Database;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\AntenneRepository;
use App\Services\AccountingService;

final class AccountingController extends BaseController
{
    private function range(Request $r): array
    {
        $ok = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $from = (string) ($r->query['from'] ?? '');
        $to = (string) ($r->query['to'] ?? '');
        return [$ok($from) ? $from : gmdate('Y-01-01'), $ok($to) ? $to : gmdate('Y-12-31')];
    }

    public function entries(Request $r): Response
    {
        [$from, $to] = $this->range($r);
        return $this->view('finance/acct_entries', [
            'title' => 'Journal comptable', 'entries' => $this->c->get(AccountingService::class)->entries($this->actor($r), $from, $to), 'from' => $from, 'to' => $to,
            'validated' => $this->c->get(AccountingService::class)->referentialValidated(),
        ]);
    }

    public function entry(Request $r): Response
    {
        $actor = $this->actor($r);
        return $this->view('finance/acct_entry', ['title' => 'Écriture comptable', 'e' => $this->c->get(AccountingService::class)->entry($actor, $r->params['uuid']), 'canReverse' => $actor->can('acct.reverse')]);
    }

    public function create(Request $r): Response
    {
        $actor = $this->actor($r);
        $acct = $this->c->get(AccountingService::class);
        return $this->view('finance/acct_entry_form', [
            'title' => 'Écriture manuelle (OD)', 'accounts' => array_values(array_filter($acct->accounts(), static fn ($a) => (int) $a['allow_manual_posting'] === 1 && (int) $a['is_active'] === 1)),
            'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)), 'errors' => [], 'in' => [],
        ]);
    }

    public function store(Request $r): Response
    {
        $actor = $this->actor($r);
        $acct = $this->c->get(AccountingService::class);
        try {
            $uuid = $acct->manualEntry($actor, $r->post, $r);
        } catch (ValidationException $e) {
            return $this->view('finance/acct_entry_form', [
                'title' => 'Écriture manuelle (OD)', 'accounts' => array_values(array_filter($acct->accounts(), static fn ($a) => (int) $a['allow_manual_posting'] === 1 && (int) $a['is_active'] === 1)),
                'antennes' => array_values(array_filter($this->c->get(AntenneRepository::class)->listInScope($actor->scope), static fn ($a) => (int) $a['is_active'] === 1)), 'errors' => $e->errors, 'in' => $r->post,
            ], 422);
        }
        $this->flash('success', 'Écriture validée : elle est désormais immuable (correction par contrepassation).');
        return $this->redirect("/finance/accounting/entries/$uuid");
    }

    public function reverse(Request $r): Response
    {
        $u = $r->params['uuid'];
        try {
            $new = $this->c->get(AccountingService::class)->reverse($this->actor($r), $u, (string) ($r->post['reason'] ?? ''), $r);
            $this->flash('success', 'Écriture contrepassée.');
            return $this->redirect("/finance/accounting/entries/$new");
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect("/finance/accounting/entries/$u");
        }
    }

    public function ledger(Request $r): Response
    {
        [$from, $to] = $this->range($r);
        $acct = $this->c->get(AccountingService::class);
        $code = (string) ($r->query['account'] ?? '411');
        return $this->view('finance/acct_ledger', ['title' => 'Grand livre', 'accounts' => $acct->accounts(), 'code' => $code, 'l' => $acct->ledger($this->actor($r), $code, $from, $to), 'from' => $from, 'to' => $to]);
    }

    public function trial(Request $r): Response
    {
        [$from, $to] = $this->range($r);
        return $this->view('finance/acct_trial', ['title' => 'Balance générale', 't' => $this->c->get(AccountingService::class)->trialBalance($this->actor($r), $from, $to), 'from' => $from, 'to' => $to]);
    }

    public function periods(Request $r): Response
    {
        $actor = $this->actor($r);
        $acct = $this->c->get(AccountingService::class);
        return $this->view('finance/acct_periods', ['title' => 'Exercices et périodes', 'periods' => $acct->periods(), 'validated' => $acct->referentialValidated(), 'canManage' => $actor->can('acct.manage'), 'canClose' => $actor->can('acct.close')]);
    }

    public function openYear(Request $r): Response
    {
        try {
            $this->c->get(AccountingService::class)->openFiscalYear($this->actor($r), (int) ($r->post['year'] ?? 0), $r);
            $this->flash('success', 'Exercice ouvert avec ses 12 périodes.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/finance/accounting/periods');
    }

    public function closePeriod(Request $r): Response
    {
        // {item} = AAAA-MM
        if (!preg_match('/^(\d{4})-(\d{2})$/', $r->params['item'], $m)) {
            throw HttpException::notFound();
        }
        $id = $this->c->get(Database::class)->value('SELECT p.id FROM accounting_periods p JOIN accounting_fiscal_years f ON f.id = p.fiscal_year_id WHERE p.start_date = ?', ["{$m[1]}-{$m[2]}-01"]);
        if (!$id) {
            throw HttpException::notFound();
        }
        try {
            $this->c->get(AccountingService::class)->closePeriod($this->actor($r), (int) $id, $r);
            $this->flash('success', 'Période clôturée.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/finance/accounting/periods');
    }
}
