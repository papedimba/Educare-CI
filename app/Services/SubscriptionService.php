<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Abonnements transport et restauration. Chaque responsable ne gère que sa catégorie. Les enfants ne sont vus que par leur identité minimale
 * (matricule, nom) : aucune donnée clinique. La facturation mensuelle ne crée que des BROUILLONS, un par payeur, jamais émis automatiquement.
 */
final class SubscriptionService
{
    public const PERMISSIONS = ['TRANSPORT' => 'subscriptions.transport', 'RESTAURATION' => 'subscriptions.catering'];

    public function __construct(private readonly Database $db, private readonly BillingService $billing, private readonly AuditLogger $audit)
    {
    }

    /** @return list<string> catégories que l'acteur peut gérer */
    public function manageable(Actor $actor): array
    {
        return array_keys(array_filter(self::PERMISSIONS, static fn (string $p): bool => $actor->can($p)));
    }

    /** @return list<array<string,mixed>> */
    public function services(Actor $actor): array
    {
        $cats = $this->manageable($actor);
        if ($cats === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($cats), '?'));
        return $this->db->all("SELECT uuid, label, category FROM service_catalog WHERE is_active = 1 AND category IN ($in) ORDER BY label", $cats);
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $svc = $this->db->one('SELECT * FROM service_catalog WHERE uuid = ? AND is_active = 1', [(string) ($in['service'] ?? '')]);
        if ($svc === null || !isset(self::PERMISSIONS[$svc['category']])) {
            throw new ValidationException(['service' => 'Service de transport ou de restauration introuvable.']);
        }
        if (!$actor->can(self::PERMISSIONS[$svc['category']])) {
            throw HttpException::forbidden();
        }
        $child = $this->db->one('SELECT id, current_antenne_id, status FROM children WHERE uuid = ?', [(string) ($in['child'] ?? '')]);
        if ($child === null || !$actor->scope->allows((int) $child['current_antenne_id']) || !in_array($child['status'], ['ADMIS', 'INSCRIT'], true)) {
            throw new ValidationException(['child' => 'Enfant introuvable dans votre périmètre.']);
        }
        $payer = $this->db->one('SELECT id, antenne_id FROM payers WHERE uuid = ? AND is_active = 1', [(string) ($in['payer'] ?? '')]);
        if ($payer === null || (int) $payer['antenne_id'] !== (int) $child['current_antenne_id']) {
            throw new ValidationException(['payer' => 'Payeur invalide pour l\'antenne de l\'enfant.']);
        }
        $start = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['start_date'] ?? ''));
        if ($start === false || $start->format('Y-m-d') !== (string) $in['start_date']) {
            throw new ValidationException(['start_date' => 'Date de début invalide.']);
        }
        $price = trim((string) ($in['unit_price'] ?? '')) === '' ? null : Money::parse((string) $in['unit_price']);
        if (trim((string) ($in['unit_price'] ?? '')) !== '' && ($price === null || $price <= 0)) {
            throw new ValidationException(['unit_price' => 'Prix mensuel : entier positif en FCFA (vide = tarif du catalogue).']);
        }
        if ($this->db->one("SELECT id FROM child_subscriptions WHERE child_id = ? AND service_id = ? AND status = 'ACTIF'", [$child['id'], $svc['id']]) !== null) {
            throw new ValidationException(['child' => 'Cet enfant a déjà un abonnement actif à ce service.']);
        }
        $uuid = Uuid::v4();
        $this->db->insert('child_subscriptions', [
            'uuid' => $uuid, 'child_id' => $child['id'], 'service_id' => $svc['id'], 'payer_id' => $payer['id'], 'antenne_id' => $child['current_antenne_id'], 'start_date' => $start->format('Y-m-d'),
            'unit_price' => $price, 'status' => 'ACTIF', 'active_key' => 1, 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('subscription.created', $actor->id, 'subscription', $uuid, null, ['category' => $svc['category']], (int) $child['current_antenne_id'], $request);
        return $uuid;
    }

    public function end(Actor $actor, string $uuid, string $endDate, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $uuid, $endDate, $request): void {
            $s = $this->db->one('SELECT s.*, c.category FROM child_subscriptions s JOIN service_catalog c ON c.id = s.service_id WHERE s.uuid = ? FOR UPDATE', [$uuid]);
            if ($s === null || !$actor->scope->allows((int) $s['antenne_id'])) {
                throw HttpException::notFound();
            }
            if (!$actor->can(self::PERMISSIONS[$s['category']])) {
                throw HttpException::forbidden();
            }
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
            if ($s['status'] !== 'ACTIF' || $d === false || $d->format('Y-m-d') !== $endDate || $endDate < $s['start_date']) {
                throw new ValidationException(['end_date' => 'Abonnement déjà terminé ou date de fin invalide.']);
            }
            $this->db->update('child_subscriptions', ['status' => 'TERMINE', 'active_key' => null, 'end_date' => $endDate], ['id' => $s['id']]);
            $this->audit->log('subscription.ended', $actor->id, 'subscription', $uuid, null, ['end' => $endDate], (int) $s['antenne_id'], $request);
        });
    }

    /** @return list<array<string,mixed>> */
    public function list(Actor $actor): array
    {
        if (!$actor->can('subscriptions.view')) {
            throw HttpException::forbidden();
        }
        [$cond, $p] = $actor->scope->sql('s.antenne_id');
        $rows = $this->db->all(
            "SELECT s.*, c.matricule, c.last_name, c.first_name, sc.label AS service_label, sc.category, py.name AS payer_name FROM child_subscriptions s
             JOIN children c ON c.id = s.child_id JOIN service_catalog sc ON sc.id = s.service_id JOIN payers py ON py.id = s.payer_id WHERE $cond ORDER BY s.status, c.last_name LIMIT 500",
            $p
        );
        // un responsable ne voit que sa catégorie ; direction et comptabilité voient tout
        if (!$actor->can('billing.view') && !$actor->can('hr.view')) {
            $mine = $this->manageable($actor);
            $rows = array_values(array_filter($rows, static fn (array $r): bool => in_array($r['category'], $mine, true)));
        }
        return $rows;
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

    /**
     * Facturation d'un mois : un brouillon par payeur, une ligne par abonnement actif sur la période, une seule fois par abonnement et par mois.
     * @return array{lines:int,drafts:int,skipped:list<string>}
     */
    public function generate(Actor $actor, string $antenneUuid, string $period, Request $request): array
    {
        if (!$actor->can('billing.manage')) {
            throw HttpException::forbidden();
        }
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
            $subs = $this->db->all(
                "SELECT s.*, c.uuid AS child_uuid, c.matricule, sc.uuid AS service_uuid, sc.label AS service_label, py.uuid AS payer_uuid FROM child_subscriptions s JOIN children c ON c.id = s.child_id
                 JOIN service_catalog sc ON sc.id = s.service_id JOIN payers py ON py.id = s.payer_id
                 WHERE s.antenne_id = ? AND s.start_date <= ? AND (s.end_date IS NULL OR s.end_date >= ?)
                   AND NOT EXISTS (SELECT 1 FROM subscription_billing b WHERE b.subscription_id = s.id AND b.period = ?) ORDER BY s.payer_id, s.id FOR UPDATE",
                [$antenne['id'], $last, $first, $period]
            );
            $skipped = [];
            $drafts = [];
            $lines = 0;
            foreach ($subs as $s) {
                $price = $s['unit_price'] !== null ? (int) $s['unit_price'] : $this->tariff((int) $s['service_id'], $year === null ? null : (int) $year['id'], (int) $antenne['id']);
                if ($price === null) {
                    $skipped[] = $s['matricule'] . ' — ' . $s['service_label'] . ' : aucun tarif applicable';
                    continue;
                }
                $pid = (int) $s['payer_id'];
                if (!isset($drafts[$pid])) {
                    $existing = $this->db->one("SELECT i.uuid, i.id FROM subscription_billing b JOIN child_subscriptions s2 ON s2.id = b.subscription_id JOIN invoices i ON i.id = b.invoice_id WHERE s2.payer_id = ? AND b.period = ? AND i.status = 'BROUILLON' LIMIT 1", [$pid, $period]);
                    $drafts[$pid] = ['uuid' => $existing['uuid'] ?? $this->billing->createDraft($actor, ['antenne' => $antenne['uuid'], 'payer' => $s['payer_uuid'], 'school_year' => $year['uuid'] ?? ''], $request), 'new' => $existing === null];
                }
                $this->billing->addLine($actor, $drafts[$pid]['uuid'], ['service' => $s['service_uuid'], 'child' => $s['child_uuid'], 'qty' => 1, 'unit_price' => (string) $price, 'description' => $s['service_label'] . ' ' . $period], $request);
                $invId = (int) $this->db->value('SELECT id FROM invoices WHERE uuid = ?', [$drafts[$pid]['uuid']]);
                $this->db->insert('subscription_billing', ['subscription_id' => $s['id'], 'period' => $period, 'invoice_id' => $invId, 'created_at' => gmdate('Y-m-d H:i:s')]);
                $lines++;
            }
            $this->audit->log('subscription.billed', $actor->id, 'antenne', $antenne['uuid'], null, ['period' => $period, 'lines' => $lines], (int) $antenne['id'], $request);
            return ['lines' => $lines, 'drafts' => count(array_filter($drafts, static fn ($d) => $d['new'])), 'skipped' => $skipped];
        });
    }
}
