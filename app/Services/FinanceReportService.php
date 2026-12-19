<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Exceptions\HttpException;

/** Rapports financiers en lecture seule, filtrés par périmètre d'antenne. Exports CSV neutralisés contre l'injection de formules. */
final class FinanceReportService
{
    public const BUCKETS = ['Non échu', '1–30 j', '31–60 j', '61–90 j', '> 90 j'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string,mixed>> balance âgée par payeur : [payer, antenne, b0..b4, total] */
    public function aged(Actor $actor): array
    {
        $this->guard($actor);
        [$cond, $p] = $actor->scope->sql('i.antenne_id');
        $rows = $this->db->all(
            "SELECT p.name AS payer, a.name AS antenne, i.due_date, (i.total - i.paid_total - i.credited_total) AS due FROM invoices i JOIN payers p ON p.id = i.payer_id JOIN antennes a ON a.id = i.antenne_id
             WHERE i.kind = 'FACTURE' AND i.status = 'EMISE' AND i.total > i.paid_total + i.credited_total AND $cond",
            $p
        );
        $today = strtotime(gmdate('Y-m-d'));
        $out = [];
        foreach ($rows as $r) {
            $late = $r['due_date'] === null ? 0 : (int) floor(($today - strtotime((string) $r['due_date'])) / 86400);
            $b = $late <= 0 ? 0 : ($late <= 30 ? 1 : ($late <= 60 ? 2 : ($late <= 90 ? 3 : 4)));
            $k = $r['antenne'] . '|' . $r['payer'];
            $out[$k] ??= ['payer' => $r['payer'], 'antenne' => $r['antenne'], 'b' => [0, 0, 0, 0, 0], 'total' => 0];
            $out[$k]['b'][$b] += (int) $r['due'];
            $out[$k]['total'] += (int) $r['due'];
        }
        usort($out, static fn ($x, $y) => $y['total'] <=> $x['total']);
        return array_values($out);
    }

    /** @return list<array<string,mixed>> encaissements confirmés par mode */
    public function collections(Actor $actor, string $from, string $to): array
    {
        $this->guard($actor);
        [$cond, $p] = $actor->scope->sql('p.antenne_id');
        return $this->db->all(
            "SELECT p.method, COUNT(*) AS n, SUM(p.amount) AS total FROM payments p WHERE p.status = 'CONFIRME' AND DATE(p.received_at) BETWEEN ? AND ? AND $cond GROUP BY p.method ORDER BY p.method",
            array_merge([$from, $to], $p)
        );
    }

    /** @return list<array<string,mixed>> dépenses approuvées par catégorie */
    public function expenses(Actor $actor, string $from, string $to): array
    {
        $this->guard($actor);
        [$cond, $p] = $actor->scope->sql('e.antenne_id');
        return $this->db->all(
            "SELECT e.category, COUNT(*) AS n, SUM(e.amount) AS total, SUM(e.paid_total) AS paid FROM expenses e WHERE e.status IN ('APPROUVEE','PAYEE') AND e.expense_date BETWEEN ? AND ? AND $cond GROUP BY e.category ORDER BY e.category",
            array_merge([$from, $to], $p)
        );
    }

    /** @return list<array<string,mixed>> */
    public function treasury(Actor $actor): array
    {
        $this->guard($actor);
        [$cond, $p] = $actor->scope->sql('f.antenne_id');
        return $this->db->all("SELECT f.name, f.type, a.name AS antenne, f.balance FROM financial_accounts f JOIN antennes a ON a.id = f.antenne_id WHERE f.is_active = 1 AND $cond ORDER BY a.name, f.name", $p);
    }

    private function guard(Actor $actor): void
    {
        if (!$actor->can('reports.finance')) {
            throw HttpException::forbidden();
        }
    }

    /** Neutralise l'injection de formules tableur (=, +, -, @, tabulation, retour chariot). */
    public static function csvCell(mixed $v): string
    {
        $s = (string) $v;
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) {
            $s = "'" . $s;
        }
        return '"' . str_replace('"', '""', $s) . '"';
    }

    /** @param list<list<mixed>> $rows */
    public static function csv(array $header, array $rows): string
    {
        $lines = [implode(';', array_map([self::class, 'csvCell'], $header))];
        foreach ($rows as $r) {
            $lines[] = implode(';', array_map([self::class, 'csvCell'], $r));
        }
        return "\xEF\xBB\xBF" . implode("\r\n", $lines) . "\r\n";
    }
}
