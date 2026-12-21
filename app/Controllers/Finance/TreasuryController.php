<?php
declare(strict_types=1);

namespace App\Controllers\Finance;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\FinanceReportService;
use App\Services\PaymentService;
use App\Services\TreasuryService;

final class TreasuryController extends BaseController
{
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

    public function transfers(Request $r): Response
    {
        $actor = $this->actor($r);
        return $this->view('finance/transfers', ['title' => 'Transferts entre comptes', 'transfers' => $this->c->get(TreasuryService::class)->transfers($actor), 'accounts' => $this->c->get(PaymentService::class)->accounts($actor)]);
    }

    public function transfer(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(TreasuryService::class)->transfer($this->actor($r), $r->post, $r), 'Transfert effectué.', '/finance/transfers');
    }

    public function closings(Request $r): Response
    {
        $actor = $this->actor($r);
        $cash = array_values(array_filter($this->c->get(PaymentService::class)->accounts($actor), static fn ($a) => $a['type'] === 'CAISSE'));
        return $this->view('finance/cash_closings', ['title' => 'Clôtures de caisse', 'closings' => $this->c->get(TreasuryService::class)->closings($actor), 'cash' => $cash, 'canClose' => $actor->can('cash.close')]);
    }

    public function close(Request $r): Response
    {
        return $this->attempt(fn () => $this->c->get(TreasuryService::class)->closeCash($this->actor($r), $r->post, $r), 'Caisse clôturée.', '/finance/cash-closings');
    }

    private function range(Request $r): array
    {
        $ok = static fn (string $d): bool => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
        $from = (string) ($r->query['from'] ?? '');
        $to = (string) ($r->query['to'] ?? '');
        return [$ok($from) ? $from : gmdate('Y-m-01'), $ok($to) ? $to : gmdate('Y-m-d')];
    }

    public function reports(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(FinanceReportService::class);
        [$from, $to] = $this->range($r);
        return $this->view('finance/reports', [
            'title' => 'Rapports financiers', 'aged' => $svc->aged($actor), 'buckets' => FinanceReportService::BUCKETS, 'collections' => $svc->collections($actor, $from, $to),
            'expenses' => $svc->expenses($actor, $from, $to), 'treasury' => $svc->treasury($actor), 'methods' => PaymentService::METHODS, 'from' => $from, 'to' => $to,
        ]);
    }

    public function export(Request $r): Response
    {
        $actor = $this->actor($r);
        $svc = $this->c->get(FinanceReportService::class);
        [$from, $to] = $this->range($r);
        $item = $r->params['item'];
        if ($item === 'impayes') {
            $csv = FinanceReportService::csv(array_merge(['Payeur', 'Antenne'], FinanceReportService::BUCKETS, ['Total']), array_map(static fn ($x) => array_merge([$x['payer'], $x['antenne']], $x['b'], [$x['total']]), $svc->aged($actor)));
        } elseif ($item === 'encaissements') {
            $csv = FinanceReportService::csv(['Mode', 'Nombre', 'Total'], array_map(static fn ($x) => [PaymentService::METHODS[$x['method']] ?? $x['method'], $x['n'], $x['total']], $svc->collections($actor, $from, $to)));
        } elseif ($item === 'depenses') {
            $csv = FinanceReportService::csv(['Catégorie', 'Nombre', 'Total', 'Payé'], array_map(static fn ($x) => [\App\Services\ExpenseService::CATEGORIES[$x['category']][0] ?? $x['category'], $x['n'], $x['total'], $x['paid']], $svc->expenses($actor, $from, $to)));
        } else {
            throw HttpException::notFound();
        }
        $this->c->get(\App\Services\AuditLogger::class)->log('report.exported', $actor->id, 'finance_report', $item, null, ['from' => $from, 'to' => $to], null, $r);
        return new Response(200, $csv, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="educare-' . $item . ($item === 'impayes' ? '-' . gmdate('Y-m-d') : '-' . $from . '_' . $to) . '.csv"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
