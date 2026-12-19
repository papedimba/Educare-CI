<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;

/**
 * Contrats et paie simplifiée. Les salaires sont des données sensibles : lecture réservée à hr.view / payroll.*, dans le périmètre d'antenne,
 * jamais dans le journal d'audit (seuls des totaux y figurent). Retenues et charges patronales sont SAISIES : aucun barème n'est codé.
 */
final class PayrollService
{
    public const TYPES = ['CDI' => 'CDI', 'CDD' => 'CDD', 'STAGE' => 'Stage', 'VACATAIRE' => 'Vacataire'];
    public const STATUSES = ['BROUILLON' => 'Brouillon', 'VALIDE' => 'Validée', 'PAYE' => 'Payée'];

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly AccountingService $acct,
        private readonly AuditLogger $audit,
    ) {
    }

    private function canSee(Actor $a): bool
    {
        return $a->can('hr.view') || $a->can('payroll.prepare') || $a->can('payroll.validate') || $a->can('payroll.pay');
    }

    private function date(string $d): ?string
    {
        $o = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $o !== false && $o->format('Y-m-d') === $d ? $d : null;
    }

    // ---------- contrats ----------

    /** @return list<array<string,mixed>> membres du personnel actifs du périmètre (identité minimale) */
    public function staffChoices(Actor $actor): array
    {
        $rows = $this->db->all("SELECT uuid, id, display_name FROM users WHERE user_type = 'STAFF' AND status = 'ACTIVE' ORDER BY display_name LIMIT 500");
        return array_values(array_filter($rows, fn (array $u): bool => $this->users->isVisible((int) $u['id'], $actor->scope)));
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function createContract(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('hr.manage')) {
            throw HttpException::forbidden();
        }
        $errors = [];
        $user = $this->db->one("SELECT id FROM users WHERE uuid = ? AND user_type = 'STAFF' AND status = 'ACTIVE'", [(string) ($in['user'] ?? '')]);
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($user === null || $antenne === null || !$actor->scope->allows((int) $antenne['id']) || !$this->users->isVisible((int) $user['id'], $actor->scope)) {
            throw new ValidationException(['user' => 'Personnel ou antenne introuvable dans votre périmètre.']);
        }
        $type = (string) ($in['contract_type'] ?? '');
        if (!isset(self::TYPES[$type])) {
            $errors['contract_type'] = 'Type de contrat invalide.';
        }
        $position = trim((string) ($in['position'] ?? ''));
        if ($position === '' || mb_strlen($position) > 120) {
            $errors['position'] = 'Poste obligatoire (120 caractères maximum).';
        }
        $salary = Money::parse((string) ($in['base_salary'] ?? ''));
        if ($salary === null || $salary <= 0) {
            $errors['base_salary'] = 'Salaire de base mensuel brut : entier positif en FCFA.';
        }
        $start = $this->date((string) ($in['start_date'] ?? ''));
        $end = trim((string) ($in['end_date'] ?? '')) === '' ? null : $this->date((string) $in['end_date']);
        if ($start === null) {
            $errors['start_date'] = 'Date de début invalide.';
        }
        if (trim((string) ($in['end_date'] ?? '')) !== '' && ($end === null || ($start !== null && $end < $start))) {
            $errors['end_date'] = 'Date de fin invalide.';
        }
        if ($type === 'CDD' && $end === null) {
            $errors['end_date'] = 'Un CDD a une date de fin.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        if ($this->db->one("SELECT id FROM staff_contracts WHERE user_id = ? AND status = 'ACTIF'", [$user['id']]) !== null) {
            throw new ValidationException(['user' => 'Cette personne a déjà un contrat actif : terminez-le avant d\'en créer un nouveau (historique conservé).']);
        }
        $uuid = Uuid::v4();
        $this->db->insert('staff_contracts', [
            'uuid' => $uuid, 'user_id' => $user['id'], 'antenne_id' => $antenne['id'], 'position' => $position, 'contract_type' => $type, 'start_date' => $start, 'end_date' => $end,
            'base_salary' => $salary, 'status' => 'ACTIF', 'active_key' => 1, 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('hr.contract_created', $actor->id, 'staff_contract', $uuid, null, ['type' => $type], (int) $antenne['id'], $request); // jamais le salaire
        return $uuid;
    }

    public function endContract(Actor $actor, string $uuid, string $endDate, Request $request): void
    {
        if (!$actor->can('hr.manage')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $endDate, $request): void {
            $c = $this->db->one('SELECT * FROM staff_contracts WHERE uuid = ? FOR UPDATE', [$uuid]);
            if ($c === null || !$actor->scope->allows((int) $c['antenne_id'])) {
                throw HttpException::notFound();
            }
            $d = $this->date($endDate);
            if ($c['status'] !== 'ACTIF' || $d === null || $d < $c['start_date']) {
                throw new ValidationException(['end_date' => 'Contrat déjà terminé ou date de fin invalide.']);
            }
            $this->db->update('staff_contracts', ['status' => 'TERMINE', 'active_key' => null, 'end_date' => $d], ['id' => $c['id']]);
            $this->audit->log('hr.contract_ended', $actor->id, 'staff_contract', $uuid, null, ['end' => $d], (int) $c['antenne_id'], $request);
        });
    }

    /** @return list<array<string,mixed>> */
    public function contracts(Actor $actor): array
    {
        if (!$this->canSee($actor)) {
            throw HttpException::forbidden();
        }
        [$cond, $p] = $actor->scope->sql('c.antenne_id');
        return $this->db->all("SELECT c.*, u.display_name, a.name AS antenne_name FROM staff_contracts c JOIN users u ON u.id = c.user_id JOIN antennes a ON a.id = c.antenne_id WHERE $cond ORDER BY c.status, u.display_name LIMIT 500", $p);
    }

    // ---------- paie ----------

    /** @return array<string,mixed> */
    public function findRun(Actor $actor, string $uuid, bool $lock = false): array
    {
        if (!$this->canSee($actor)) {
            throw HttpException::forbidden();
        }
        $r = $this->db->one('SELECT r.*, a.name AS antenne_name FROM payroll_runs r JOIN antennes a ON a.id = r.antenne_id WHERE r.uuid = ?' . ($lock ? ' FOR UPDATE' : ''), [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $r;
    }

    /** @return list<array<string,mixed>> */
    public function runs(Actor $actor): array
    {
        if (!$this->canSee($actor)) {
            throw HttpException::forbidden();
        }
        [$cond, $p] = $actor->scope->sql('r.antenne_id');
        return $this->db->all("SELECT r.*, a.name AS antenne_name FROM payroll_runs r JOIN antennes a ON a.id = r.antenne_id WHERE $cond ORDER BY r.period DESC, r.id DESC LIMIT 100", $p);
    }

    /** @return array<string,mixed> */
    public function showRun(Actor $actor, string $uuid): array
    {
        $r = $this->findRun($actor, $uuid);
        $r['lines'] = $this->db->all('SELECT l.*, u.display_name, c.position FROM payroll_lines l JOIN users u ON u.id = l.user_id JOIN staff_contracts c ON c.id = l.contract_id WHERE l.run_id = ? ORDER BY u.display_name', [$r['id']]);
        $r['accounts'] = $this->db->all('SELECT uuid, name, balance, type FROM financial_accounts WHERE antenne_id = ? AND is_active = 1 ORDER BY name', [$r['antenne_id']]);
        return $r;
    }

    /** Ouvre la paie d'un mois d'une antenne : une ligne par contrat actif sur la période. */
    public function createRun(Actor $actor, string $antenneUuid, string $period, Request $request): string
    {
        if (!$actor->can('payroll.prepare')) {
            throw HttpException::forbidden();
        }
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [$antenneUuid]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        if (!preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $period) || $period > gmdate('Y-m')) {
            throw new ValidationException(['period' => 'Période invalide (AAAA-MM, pas dans le futur).']);
        }
        if ($this->db->one('SELECT id FROM payroll_runs WHERE antenne_id = ? AND period = ?', [$antenne['id'], $period]) !== null) {
            throw new ValidationException(['period' => 'La paie de cette période existe déjà pour cette antenne.']);
        }
        $first = "$period-01";
        $last = date('Y-m-t', strtotime($first));
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $antenne, $period, $first, $last, $uuid, $request): void {
            $rid = $this->db->insert('payroll_runs', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'period' => $period, 'status' => 'BROUILLON', 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $contracts = $this->db->all('SELECT * FROM staff_contracts WHERE antenne_id = ? AND start_date <= ? AND (end_date IS NULL OR end_date >= ?) ORDER BY id', [$antenne['id'], $last, $first]);
            if ($contracts === []) {
                throw new ValidationException(['period' => 'Aucun contrat actif sur cette période pour cette antenne.']);
            }
            foreach ($contracts as $c) {
                $this->db->insert('payroll_lines', ['run_id' => $rid, 'contract_id' => $c['id'], 'user_id' => $c['user_id'], 'gross' => $c['base_salary'], 'deductions' => 0, 'employer_charges' => 0, 'net' => $c['base_salary']]);
            }
            $this->recalc($rid);
            $this->audit->log('payroll.run_created', $actor->id, 'payroll_run', $uuid, null, ['period' => $period], (int) $antenne['id'], $request);
        });
        return $uuid;
    }

    private function recalc(int $runId): void
    {
        $this->db->execute(
            'UPDATE payroll_runs SET total_gross = (SELECT COALESCE(SUM(gross),0) FROM payroll_lines WHERE run_id = ?), total_deductions = (SELECT COALESCE(SUM(deductions),0) FROM payroll_lines WHERE run_id = ?),
             total_employer = (SELECT COALESCE(SUM(employer_charges),0) FROM payroll_lines WHERE run_id = ?), total_net = (SELECT COALESCE(SUM(net),0) FROM payroll_lines WHERE run_id = ?) WHERE id = ?',
            [$runId, $runId, $runId, $runId, $runId]
        );
    }

    /** Saisie des retenues salariales et charges patronales d'une ligne, ou d'une prime (brut ajusté). @param array<string,mixed> $in */
    public function updateLine(Actor $actor, string $runUuid, int $lineId, array $in, Request $request): void
    {
        if (!$actor->can('payroll.prepare')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $runUuid, $lineId, $in, $request): void {
            $run = $this->findRun($actor, $runUuid, true);
            if ($run['status'] !== 'BROUILLON') {
                throw new ValidationException(['run' => 'Une paie validée ne se modifie plus.']);
            }
            $line = $this->db->one('SELECT * FROM payroll_lines WHERE id = ? AND run_id = ?', [$lineId, $run['id']]) ?? throw HttpException::notFound();
            $gross = trim((string) ($in['gross'] ?? '')) === '' ? (int) $line['gross'] : Money::parse((string) $in['gross']);
            $ded = trim((string) ($in['deductions'] ?? '')) === '' ? 0 : Money::parse((string) $in['deductions']);
            $emp = trim((string) ($in['employer_charges'] ?? '')) === '' ? 0 : Money::parse((string) $in['employer_charges']);
            if ($gross === null || $gross <= 0 || $ded === null || $emp === null) {
                throw new ValidationException(['gross' => 'Montants : entiers positifs en FCFA.']);
            }
            if ($ded > $gross) {
                throw new ValidationException(['deductions' => 'Les retenues ne peuvent pas dépasser le brut.']);
            }
            $this->db->update('payroll_lines', ['gross' => $gross, 'deductions' => $ded, 'employer_charges' => $emp, 'net' => $gross - $ded], ['id' => $lineId]);
            $this->recalc((int) $run['id']);
            $this->audit->log('payroll.line_updated', $actor->id, 'payroll_run', $runUuid, null, null, (int) $run['antenne_id'], $request);
        });
    }

    /** Validation par une autre personne que le préparateur : comptabilise 661 / 421 / 431. */
    public function validate(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('payroll.validate')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $request): void {
            $run = $this->findRun($actor, $uuid, true);
            if ((int) $run['created_by'] === $actor->id) {
                throw HttpException::forbidden(); // quatre yeux
            }
            if ($run['status'] !== 'BROUILLON') {
                throw new ValidationException(['run' => 'Paie déjà validée.']);
            }
            $gross = (int) $run['total_gross'];
            $emp = (int) $run['total_employer'];
            $ded = (int) $run['total_deductions'];
            $net = (int) $run['total_net'];
            if ($gross <= 0 || $gross + $emp !== $net + $ded + $emp) {
                throw new ValidationException(['run' => 'Paie vide ou incohérente.']);
            }
            $lines = [['account' => '661', 'debit' => $gross + $emp, 'label' => 'Paie ' . $run['period']], ['account' => '421', 'credit' => $net, 'label' => 'Net à payer']];
            if ($ded + $emp > 0) {
                $lines[] = ['account' => '431', 'credit' => $ded + $emp, 'label' => 'Retenues et charges sociales'];
            }
            $e = $this->acct->post('OD', gmdate('Y-m-d'), 'Paie ' . $run['period'] . ' — ' . $run['antenne_name'], (int) $run['antenne_id'], 'PAYROLL', $uuid, $lines, $actor->id);
            $this->db->update('payroll_runs', ['status' => 'VALIDE', 'validated_by' => $actor->id, 'validated_at' => gmdate('Y-m-d H:i:s'), 'validation_entry_id' => $e['id']], ['id' => $run['id']]);
            $this->audit->log('payroll.validated', $actor->id, 'payroll_run', $uuid, null, ['period' => $run['period']], (int) $run['antenne_id'], $request);
        });
    }

    /** Paiement du net total depuis un compte financier de l'antenne (jamais de solde négatif). */
    public function pay(Actor $actor, string $uuid, string $accountUuid, Request $request): void
    {
        if (!$actor->can('payroll.pay')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $uuid, $accountUuid, $request): void {
            $run = $this->findRun($actor, $uuid, true);
            if ($run['status'] !== 'VALIDE') {
                throw new ValidationException(['run' => 'Seule une paie validée et non payée se règle.']);
            }
            $fa = $this->db->one('SELECT f.*, a.code AS acc_code FROM financial_accounts f JOIN accounts a ON a.id = f.account_id WHERE f.uuid = ? AND f.is_active = 1 FOR UPDATE', [$accountUuid]);
            if ($fa === null || (int) $fa['antenne_id'] !== (int) $run['antenne_id']) {
                throw new ValidationException(['account' => 'Compte financier invalide pour l\'antenne de la paie.']);
            }
            $net = (int) $run['total_net'];
            if ((int) $fa['balance'] < $net) {
                throw new ValidationException(['account' => 'Solde du compte « ' . $fa['name'] . ' » insuffisant pour le net à payer.']);
            }
            $e = $this->acct->post(PaymentService::ACCOUNT_TYPES[$fa['type']][2], gmdate('Y-m-d'), 'Paiement des salaires ' . $run['period'], (int) $run['antenne_id'], 'PAYROLL_PAY', $uuid, [
                ['account' => '421', 'debit' => $net, 'label' => 'Salaires ' . $run['period']], ['account' => $fa['acc_code'], 'credit' => $net, 'label' => 'Salaires ' . $run['period']],
            ], $actor->id);
            $balance = (int) $fa['balance'] - $net;
            $now = gmdate('Y-m-d H:i:s');
            $this->db->update('financial_accounts', ['balance' => $balance], ['id' => $fa['id']]);
            $this->db->insert('financial_transactions', ['financial_account_id' => $fa['id'], 'direction' => 'OUT', 'amount' => $net, 'occurred_at' => $now, 'source_type' => 'PAYROLL_PAY', 'source_id' => $uuid, 'balance_after' => $balance]);
            $this->db->update('payroll_runs', ['status' => 'PAYE', 'paid_by' => $actor->id, 'paid_at' => $now, 'financial_account_id' => $fa['id'], 'payment_entry_id' => $e['id']], ['id' => $run['id']]);
            $this->audit->log('payroll.paid', $actor->id, 'payroll_run', $uuid, null, ['period' => $run['period']], (int) $run['antenne_id'], $request);
        });
    }
}
