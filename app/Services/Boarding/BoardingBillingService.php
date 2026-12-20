<?php
declare(strict_types=1);

namespace App\Services\Boarding;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\BillingService;

/**
 * Facturation de l'internat : FORFAIT (prix mensuel fixe) ou JOURS (prix par nuit de présence, facturé le mois écoulé).
 * Brouillons de facture uniquement (jamais émis automatiquement) ; une facturation par admission et par mois (idempotent).
 */
final class BoardingBillingService
{
    public const MODES = ['FORFAIT' => 'Forfait mensuel', 'JOURS' => 'Jours de présence (par nuit)'];

    public function __construct(private readonly Database $db, private readonly BillingService $billing, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array<string,mixed>> admissions actives du périmètre avec leurs paramètres */
    public function rows(Actor $actor): array
    {
        $this->need($actor);
        [$cond, $p] = $actor->scope->sql('a.antenne_id');
        return $this->db->all(
            "SELECT a.uuid, a.start_date, c.matricule, c.first_name, c.last_name, an.name AS antenne_name, b.mode, b.unit_price, sc.label AS service_label, py.name AS payer_name,
                    (SELECT MAX(r.period) FROM boarding_billing_runs r WHERE r.admission_id = a.id) AS last_period
             FROM boarding_admissions a JOIN children c ON c.id = a.child_id JOIN antennes an ON an.id = a.antenne_id
             LEFT JOIN boarding_billing b ON b.admission_id = a.id LEFT JOIN service_catalog sc ON sc.id = b.service_id LEFT JOIN payers py ON py.id = b.payer_id
             WHERE $cond AND a.status = 'ACTIVE' ORDER BY c.last_name, c.first_name LIMIT 500",
            $p
        );
    }

    /** @return array{services:list<array<string,mixed>>,payers:list<array<string,mixed>>} */
    public function options(Actor $actor): array
    {
        $this->need($actor);
        [$cond, $p] = $actor->scope->sql('antenne_id');
        return [
            'services' => $this->db->all("SELECT uuid, label FROM service_catalog WHERE is_active = 1 AND category = 'INTERNAT' ORDER BY label"),
            'payers' => $this->db->all("SELECT uuid, name FROM payers WHERE is_active = 1 AND $cond ORDER BY name LIMIT 500", $p),
        ];
    }

    /** @param array<string,mixed> $in */
    public function configure(Actor $actor, array $in, Request $request): void
    {
        $this->need($actor);
        $a = $this->db->one("SELECT a.*, c.current_antenne_id FROM boarding_admissions a JOIN children c ON c.id = a.child_id WHERE a.uuid = ? AND a.status = 'ACTIVE'", [(string) ($in['admission'] ?? '')]);
        if ($a === null || !$actor->scope->allows((int) $a['antenne_id'])) {
            throw HttpException::notFound();
        }
        $mode = (string) ($in['mode'] ?? '');
        if (!isset(self::MODES[$mode])) {
            throw new ValidationException(['mode' => 'Mode de facturation invalide.']);
        }
        $svc = $this->db->one("SELECT id FROM service_catalog WHERE uuid = ? AND is_active = 1 AND category = 'INTERNAT'", [(string) ($in['service'] ?? '')]);
        if ($svc === null) {
            throw new ValidationException(['service' => 'Choisissez un service du catalogue de catégorie Internat.']);
        }
        $payer = $this->db->one('SELECT id, antenne_id FROM payers WHERE uuid = ? AND is_active = 1', [(string) ($in['payer'] ?? '')]);
        if ($payer === null || (int) $payer['antenne_id'] !== (int) $a['antenne_id']) {
            throw new ValidationException(['payer' => 'Payeur invalide pour l\'antenne de l\'enfant.']);
        }
        $raw = trim((string) ($in['unit_price'] ?? ''));
        $price = $raw === '' ? null : Money::parse($raw);
        if ($raw !== '' && ($price === null || $price <= 0)) {
            throw new ValidationException(['unit_price' => 'Prix : entier positif en FCFA (vide = tarif du catalogue).']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO boarding_billing (admission_id, mode, service_id, payer_id, unit_price, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE mode = VALUES(mode), service_id = VALUES(service_id), payer_id = VALUES(payer_id), unit_price = VALUES(unit_price), updated_at = VALUES(updated_at)',
            [$a['id'], $mode, $svc['id'], $payer['id'], $price, $actor->id, $now, $now]
        );
        $this->audit->log('boarding.billing_configured', $actor->id, 'boarding_admission', $a['uuid'], null, ['mode' => $mode], (int) $a['antenne_id'], $request);
    }

    /** @return array{lines:int,drafts:int,skipped:list<string>} */
    public function generate(Actor $actor, string $antenneUuid, string $period, Request $request): array
    {
        $this->need($actor);
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [$antenneUuid]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) || $period > gmdate('Y-m')) {
            throw new ValidationException(['period' => 'Période invalide (AAAA-MM, pas dans le futur).']);
        }
        $first = "$period-01";
        $last = date('Y-m-t', strtotime($first));
        $year = $this->db->one('SELECT id, uuid FROM school_years WHERE start_date <= ? AND end_date >= ? ORDER BY start_date DESC LIMIT 1', [$first, $first]);
        return $this->db->transaction(function () use ($actor, $antenne, $period, $first, $last, $year, $request): array {
            $rows = $this->db->all(
                "SELECT a.id AS admission_id, a.start_date, a.end_date, c.uuid AS child_uuid, c.matricule, b.mode, b.unit_price, b.payer_id, b.service_id, sc.uuid AS service_uuid, sc.label AS service_label, py.uuid AS payer_uuid
                 FROM boarding_admissions a JOIN children c ON c.id = a.child_id JOIN boarding_billing b ON b.admission_id = a.id
                 JOIN service_catalog sc ON sc.id = b.service_id JOIN payers py ON py.id = b.payer_id
                 WHERE a.antenne_id = ? AND a.start_date <= ? AND (a.end_date IS NULL OR a.end_date >= ?)
                   AND NOT EXISTS (SELECT 1 FROM boarding_billing_runs r WHERE r.admission_id = a.id AND r.period = ?) ORDER BY b.payer_id, a.id FOR UPDATE",
                [$antenne['id'], $last, $first, $period]
            );
            $skipped = [];
            $drafts = [];
            $lines = 0;
            foreach ($rows as $s) {
                if ($s['mode'] === 'JOURS' && $period >= gmdate('Y-m')) {
                    $skipped[] = $s['matricule'] . ' : les jours de présence ne se facturent qu\'une fois le mois écoulé';
                    continue;
                }
                $price = $s['unit_price'] !== null ? (int) $s['unit_price'] : $this->tariff((int) $s['service_id'], $year === null ? null : (int) $year['id'], (int) $antenne['id']);
                if ($price === null) {
                    $skipped[] = $s['matricule'] . ' : aucun tarif applicable';
                    continue;
                }
                $qty = 1;
                if ($s['mode'] === 'JOURS') {
                    $qty = (int) $this->db->value("SELECT COUNT(*) FROM boarding_nights WHERE admission_id = ? AND status = 'PRESENT' AND night_date BETWEEN ? AND ?", [$s['admission_id'], $first, $last]);
                    if ($qty === 0) {
                        $skipped[] = $s['matricule'] . ' : aucune nuit de présence en ' . $period;
                        continue;
                    }
                }
                $pid = (int) $s['payer_id'];
                if (!isset($drafts[$pid])) {
                    $existing = $this->db->one("SELECT i.uuid FROM boarding_billing_runs r JOIN boarding_billing b2 ON b2.admission_id = r.admission_id JOIN invoices i ON i.id = r.invoice_id WHERE b2.payer_id = ? AND r.period = ? AND i.status = 'BROUILLON' LIMIT 1", [$pid, $period]);
                    $drafts[$pid] = ['uuid' => $existing['uuid'] ?? $this->billing->createDraft($actor, ['antenne' => $antenne['uuid'], 'payer' => $s['payer_uuid'], 'school_year' => $year['uuid'] ?? ''], $request), 'new' => $existing === null];
                }
                $desc = $s['mode'] === 'JOURS' ? "{$s['service_label']} {$period} : $qty nuit(s)" : "{$s['service_label']} {$period} (forfait mensuel)";
                $this->billing->addLine($actor, $drafts[$pid]['uuid'], ['service' => $s['service_uuid'], 'child' => $s['child_uuid'], 'qty' => $qty, 'unit_price' => (string) $price, 'description' => $desc], $request);
                $invId = (int) $this->db->value('SELECT id FROM invoices WHERE uuid = ?', [$drafts[$pid]['uuid']]);
                $this->db->insert('boarding_billing_runs', ['admission_id' => $s['admission_id'], 'period' => $period, 'mode' => $s['mode'], 'quantity' => $qty, 'unit_price' => $price, 'invoice_id' => $invId, 'created_at' => gmdate('Y-m-d H:i:s')]);
                $lines++;
            }
            $this->audit->log('boarding.billed', $actor->id, 'antenne', $antenne['uuid'], null, ['period' => $period, 'lines' => $lines], (int) $antenne['id'], $request);
            return ['lines' => $lines, 'drafts' => count(array_filter($drafts, static fn ($d) => $d['new'])), 'skipped' => $skipped];
        });
    }

    private function tariff(int $serviceId, ?int $yearId, int $antenneId): ?int
    {
        if ($yearId === null) {
            return null;
        }
        $v = $this->db->value('SELECT amount FROM tariffs WHERE service_id = ? AND school_year_id = ? AND antenne_id = ?', [$serviceId, $yearId, $antenneId])
            ?? $this->db->value('SELECT amount FROM tariffs WHERE service_id = ? AND school_year_id = ? AND antenne_id IS NULL', [$serviceId, $yearId]);
        return $v === null || $v === false ? null : (int) $v;
    }

    private function need(Actor $actor): void
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
    }
}
