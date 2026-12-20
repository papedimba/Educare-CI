<?php
declare(strict_types=1);

namespace App\Services\Coaching;

use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\BillingService;
use App\Services\Portal\NotificationService;

/**
 * Formations parentales : sessions par antenne, inscription des responsables légaux (par le personnel ou depuis le portail), présences.
 * Sans `coaching.manage`, un formateur ne voit que les sessions qu'il anime.
 */
final class CoachingWorkshopService
{
    public const ATTENDANCE = ['PRESENT' => 'Présent', 'ABSENT' => 'Absent'];

    public function __construct(
        private readonly Database $db,
        private readonly AccessControl $access,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
        private readonly BillingService $billing,
    ) {
    }

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    /** @return list<array<string,mixed>> */
    public function workshops(Actor $actor): array
    {
        $this->need($actor, 'coaching.view');
        [$cond, $p] = $actor->scope->sql('w.antenne_id');
        $sql = "SELECT w.uuid, w.title, w.theme, w.workshop_date, w.start_time, w.end_time, w.capacity, w.fee, w.status, a.name AS antenne_name, u.display_name AS trainer_name,
                       (SELECT COUNT(*) FROM coaching_registrations r WHERE r.workshop_id = w.id AND r.status = 'INSCRIT') AS registered
                FROM coaching_workshops w JOIN antennes a ON a.id = w.antenne_id LEFT JOIN users u ON u.id = w.trainer_id WHERE $cond";
        if (!$actor->can('coaching.manage') && !$actor->can('billing.manage')) {
            $sql .= ' AND w.trainer_id = ?';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY w.workshop_date DESC, w.start_time DESC LIMIT 300', $p);
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor, 'coaching.manage');
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $title = trim((string) ($in['title'] ?? ''));
        $theme = trim((string) ($in['theme'] ?? ''));
        $loc = trim((string) ($in['location'] ?? ''));
        $date = (string) ($in['workshop_date'] ?? '');
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        $cap = filter_var($in['capacity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]]);
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $e = [];
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $e['title'] = 'Titre de 3 à 150 caractères.';
        }
        if (mb_strlen($theme) > 100 || mb_strlen($loc) > 150) {
            $e['theme'] = 'Thème 100 et lieu 150 caractères maximum.';
        }
        if ($d === false || $d->format('Y-m-d') !== $date || $date < gmdate('Y-m-d') || $date > gmdate('Y-m-d', strtotime('+730 days'))) {
            $e['workshop_date'] = 'Date invalide (aujourd\'hui à +2 ans).';
        }
        if (!preg_match($hm, $start) || !preg_match($hm, $end) || $end <= $start) {
            $e['start_time'] = 'Horaires invalides (HH:MM, fin après début).';
        }
        if ($cap === false) {
            $e['capacity'] = 'Capacité de 1 à 300.';
        }
        $feeRaw = trim((string) ($in['fee'] ?? ''));
        $fee = $feeRaw === '' ? 0 : Money::parse($feeRaw);
        if ($fee === null) {
            $e['fee'] = 'Tarif : entier en FCFA (vide ou 0 = gratuit).';
        }
        $url = trim((string) ($in['connection_url'] ?? ''));
        if ($url !== '' && (mb_strlen($url) > 255 || !preg_match('#^https://[^\s<>"\']+$#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false)) {
            $e['connection_url'] = 'Lien de connexion : adresse https valide de 255 caractères maximum (facultatif).';
        }
        $trainer = null;
        if (($in['trainer'] ?? '') !== '') {
            $trainer = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [(string) $in['trainer']]);
            if ($trainer === null || !$this->access->scopeFor((int) $trainer['id'])->allows((int) $antenne['id']) || !$this->access->can((int) $trainer['id'], 'coaching.coach')) {
                $e['trainer'] = 'Formateur invalide pour cette antenne.';
            }
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('coaching_workshops', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'title' => $title, 'theme' => $theme ?: null, 'workshop_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'location' => $loc ?: null, 'capacity' => $cap, 'fee' => $fee, 'connection_url' => $url === '' ? null : $url, 'trainer_id' => $trainer['id'] ?? null, 'status' => 'PLANIFIE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('coaching.workshop_created', $actor->id, 'coaching_workshop', $uuid, null, ['title' => $title], (int) $antenne['id'], $request);
        if ($trainer !== null) {
            $this->notifications->notifyUser((int) $trainer['id'], 'Coaching parental', 'Vous animez une formation parentale.', '/coaching/workshops/' . $uuid);
        }
        return $uuid;
    }

    /** @return array<string,mixed> */
    public function workshop(Actor $actor, string $uuid): array
    {
        $this->need($actor, 'coaching.view');
        $w = $this->db->one('SELECT w.*, a.name AS antenne_name, u.display_name AS trainer_name FROM coaching_workshops w JOIN antennes a ON a.id = w.antenne_id LEFT JOIN users u ON u.id = w.trainer_id WHERE w.uuid = ?', [$uuid]);
        if ($w === null || !$actor->scope->allows((int) $w['antenne_id']) || !($actor->can('coaching.manage') || $actor->can('billing.manage') || (int) ($w['trainer_id'] ?? 0) === $actor->id)) {
            throw HttpException::notFound();
        }
        return $w;
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'coaching.manage');
        $w = $this->workshop($actor, $uuid);
        if ($w['status'] !== 'PLANIFIE') {
            throw new ValidationException(['workshop' => 'Déjà annulée.']);
        }
        if ($this->db->one('SELECT 1 AS x FROM coaching_registrations WHERE workshop_id = ? AND attendance IS NOT NULL', [$w['id']]) !== null) {
            throw new ValidationException(['workshop' => 'Une formation dont l\'appel est fait ne s\'annule pas.']);
        }
        if ($this->db->one("SELECT 1 AS x FROM coaching_registrations WHERE workshop_id = ? AND status = 'INSCRIT' AND invoice_id IS NOT NULL", [$w['id']]) !== null) {
            throw new ValidationException(['workshop' => 'Des inscriptions sont facturées : annulez les factures par un avoir avant d\'annuler la formation.']);
        }
        $this->db->update('coaching_workshops', ['status' => 'ANNULE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $w['id']]);
        $this->audit->log('coaching.workshop_cancelled', $actor->id, 'coaching_workshop', $uuid, null, null, (int) $w['antenne_id'], $request);
        foreach ($this->db->all("SELECT g.user_id FROM coaching_registrations r JOIN guardians g ON g.id = r.guardian_id WHERE r.workshop_id = ? AND r.status = 'INSCRIT' AND g.user_id IS NOT NULL", [$w['id']]) as $g) {
            $this->notifications->notifyUser((int) $g['user_id'], 'Coaching parental', 'Une formation parentale à laquelle vous étiez inscrit(e) a été annulée.', null);
        }
    }

    // ---------- inscriptions ----------

    /** @return list<array<string,mixed>> */
    public function registrations(array $w): array
    {
        return $this->db->all("SELECT r.uuid, r.attendance, r.registered_via, r.invoice_id, i.uuid AS invoice_uuid, i.status AS invoice_status, g.first_name, g.last_name FROM coaching_registrations r JOIN guardians g ON g.id = r.guardian_id LEFT JOIN invoices i ON i.id = r.invoice_id WHERE r.workshop_id = ? AND r.status = 'INSCRIT' ORDER BY g.last_name, g.first_name", [$w['id']]);
    }

    /** Responsables ayant un lien actif avec un enfant inscrit de l'antenne, pas déjà inscrits. @return list<array<string,mixed>> */
    public function guardianCandidates(array $w): array
    {
        return $this->db->all(
            "SELECT DISTINCT g.uuid, g.first_name, g.last_name FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id AND cg.valid_to IS NULL JOIN children c ON c.id = cg.child_id AND c.current_antenne_id = ? AND c.status = 'INSCRIT'
             WHERE NOT EXISTS (SELECT 1 FROM coaching_registrations r WHERE r.workshop_id = ? AND r.guardian_id = g.id AND r.status = 'INSCRIT') ORDER BY g.last_name, g.first_name LIMIT 300",
            [$w['antenne_id'], $w['id']]
        );
    }

    public function register(Actor $actor, string $workshopUuid, string $guardianUuid, Request $request): void
    {
        $this->need($actor, 'coaching.manage');
        $w = $this->workshop($actor, $workshopUuid);
        $g = $this->db->one(
            "SELECT DISTINCT g.id FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id AND cg.valid_to IS NULL JOIN children c ON c.id = cg.child_id AND c.current_antenne_id = ? AND c.status = 'INSCRIT' WHERE g.uuid = ?",
            [$w['antenne_id'], $guardianUuid]
        );
        if ($g === null) {
            throw new ValidationException(['guardian' => 'Responsable lié à un enfant inscrit de cette antenne requis.']);
        }
        $this->insertRegistration((int) $w['id'], (int) $g['id'], 'STAFF', $actor->id, $request);
    }

    /** Inscription par le parent connecté (droit `portal.coaching.register` vérifié par PortalAccess). @param array<string,mixed> $link */
    public function registerFromPortal(array $link, int $userId, string $workshopUuid, Request $request): void
    {
        if ((int) $link['has_parental_authority'] !== 1) {
            throw HttpException::forbidden();
        }
        $w = $this->db->one('SELECT id, antenne_id FROM coaching_workshops WHERE uuid = ?', [$workshopUuid]);
        if ($w === null || (int) $w['antenne_id'] !== (int) $link['current_antenne_id']) {
            throw HttpException::notFound();
        }
        $this->insertRegistration((int) $w['id'], (int) $link['guardian']['id'], 'PORTAL', $userId, $request);
    }

    private function insertRegistration(int $workshopId, int $guardianId, string $via, int $userId, Request $request): void
    {
        $this->db->transaction(function () use ($workshopId, $guardianId, $via, $userId, $request): void {
            $w = $this->db->one('SELECT * FROM coaching_workshops WHERE id = ? FOR UPDATE', [$workshopId]);
            if ($w['status'] !== 'PLANIFIE' || $w['workshop_date'] < gmdate('Y-m-d')) {
                throw new ValidationException(['workshop' => 'Cette formation n\'est plus ouverte aux inscriptions.']);
            }
            if ($this->db->one("SELECT id FROM coaching_registrations WHERE workshop_id = ? AND guardian_id = ? AND status = 'INSCRIT'", [$workshopId, $guardianId]) !== null) {
                throw new ValidationException(['guardian' => 'Déjà inscrit(e).']);
            }
            if ((int) $this->db->value("SELECT COUNT(*) FROM coaching_registrations WHERE workshop_id = ? AND status = 'INSCRIT'", [$workshopId]) >= (int) $w['capacity']) {
                throw new ValidationException(['workshop' => 'Formation complète.']);
            }
            $uuid = Uuid::v4();
            $this->db->insert('coaching_registrations', ['uuid' => $uuid, 'workshop_id' => $workshopId, 'guardian_id' => $guardianId, 'antenne_id' => $w['antenne_id'], 'status' => 'INSCRIT', 'active_key' => 1, 'registered_via' => $via, 'registered_by' => $userId, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log($via === 'PORTAL' ? 'coaching.registered_portal' : 'coaching.registered', $userId, 'coaching_registration', $uuid, null, null, (int) $w['antenne_id'], $request);
        });
    }

    /** Annulation par le personnel gestionnaire. */
    public function cancelRegistration(Actor $actor, string $uuid, Request $request): string
    {
        $this->need($actor, 'coaching.manage');
        $r = $this->db->one('SELECT r.*, w.uuid AS workshop_uuid FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE r.uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        $this->dropRegistration($r, $actor->id, $request);
        return (string) $r['workshop_uuid'];
    }

    /** Annulation par le parent de sa propre inscription (avant la date, sans appel). @param array<string,mixed> $link */
    public function cancelFromPortal(array $link, int $userId, string $uuid, Request $request): void
    {
        $r = $this->db->one('SELECT r.*, w.workshop_date FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE r.uuid = ? AND r.guardian_id = ?', [$uuid, $link['guardian']['id']]);
        if ($r === null) {
            throw HttpException::notFound();
        }
        if ($r['workshop_date'] < gmdate('Y-m-d')) {
            throw new ValidationException(['registration' => 'Annulation impossible : contactez l\'établissement.']);
        }
        $this->dropRegistration($r, $userId, $request);
    }

    private function dropRegistration(array $r, int $userId, Request $request): void
    {
        if ($r['status'] !== 'INSCRIT') {
            throw new ValidationException(['registration' => 'Déjà annulée.']);
        }
        if ($r['invoice_id'] !== null) {
            throw new ValidationException(['registration' => 'Une facture existe : contactez l\'établissement (avoir nécessaire avant annulation).']);
        }
        if ($r['attendance'] !== null) {
            throw new ValidationException(['registration' => 'Appel déjà fait : inscription conservée.']);
        }
        $this->db->update('coaching_registrations', ['status' => 'ANNULE', 'active_key' => null], ['id' => $r['id']]);
        $this->audit->log('coaching.registration_cancelled', $userId, 'coaching_registration', $r['uuid'], null, null, (int) $r['antenne_id'], $request);
    }

    /** @param array<string,mixed> $statuses uuid d'inscription => statut */
    public function record(Actor $actor, string $workshopUuid, array $statuses, Request $request): int
    {
        $this->need($actor, 'coaching.view');
        $w = $this->workshop($actor, $workshopUuid);
        if (!$actor->can('coaching.manage') && !($actor->can('coaching.coach') && (int) $w['trainer_id'] === $actor->id)) {
            throw HttpException::forbidden();
        }
        if ($w['status'] !== 'PLANIFIE') {
            throw new ValidationException(['workshop' => 'Formation annulée.']);
        }
        if ($w['workshop_date'] > gmdate('Y-m-d')) {
            throw new ValidationException(['workshop' => 'On ne fait pas l\'appel d\'une formation à venir.']);
        }
        $n = 0;
        $this->db->transaction(function () use ($actor, $w, $statuses, &$n): void {
            foreach ($statuses as $ru => $st) {
                if ($st === '' || $st === null) {
                    continue;
                }
                if (!isset(self::ATTENDANCE[(string) $st])) {
                    throw new ValidationException(['status' => 'Statut invalide.']);
                }
                $r = $this->db->one("SELECT id FROM coaching_registrations WHERE uuid = ? AND workshop_id = ? AND status = 'INSCRIT'", [(string) $ru, $w['id']]);
                if ($r === null) {
                    throw new ValidationException(['status' => 'Inscription inconnue pour cette formation.']);
                }
                $this->db->update('coaching_registrations', ['attendance' => (string) $st, 'recorded_by' => $actor->id, 'recorded_at' => gmdate('Y-m-d H:i:s')], ['id' => $r['id']]);
                $n++;
            }
        });
        $this->audit->log('coaching.attendance_recorded', $actor->id, 'coaching_workshop', $workshopUuid, null, ['count' => $n], (int) $w['antenne_id'], $request);
        return $n;
    }

    /** Formations ouvertes aux inscriptions pour un responsable (antenne, à venir, non complètes, pas déjà inscrit). @return list<array<string,mixed>> */
    public function openFor(int $antenneId, int $guardianId): array
    {
        return $this->db->all(
            "SELECT w.uuid, w.title, w.theme, w.workshop_date, w.start_time, w.end_time, w.location, w.fee FROM coaching_workshops w
             WHERE w.antenne_id = ? AND w.status = 'PLANIFIE' AND w.workshop_date >= ?
               AND (SELECT COUNT(*) FROM coaching_registrations r WHERE r.workshop_id = w.id AND r.status = 'INSCRIT') < w.capacity
               AND NOT EXISTS (SELECT 1 FROM coaching_registrations r WHERE r.workshop_id = w.id AND r.guardian_id = ? AND r.status = 'INSCRIT')
             ORDER BY w.workshop_date, w.start_time LIMIT 30",
            [$antenneId, gmdate('Y-m-d'), $guardianId]
        );
    }

    /** @return list<array<string,mixed>> inscriptions du responsable */
    public function mine(int $guardianId): array
    {
        return $this->db->all(
            "SELECT r.uuid AS registration_uuid, r.attendance, w.title, w.theme, w.workshop_date, w.start_time, w.end_time, w.location, w.fee, w.connection_url, w.status AS workshop_status
             FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE r.guardian_id = ? AND r.status = 'INSCRIT' AND w.workshop_date >= ? ORDER BY w.workshop_date LIMIT 30",
            [$guardianId, gmdate('Y-m-d', strtotime('-90 days'))]
        );
    }

    // ---------- facturation (brouillons uniquement) ----------

    /** @return array{services:list<array<string,mixed>>,payers:list<array<string,mixed>>} */
    public function billingOptions(Actor $actor, array $w): array
    {
        $this->need($actor, 'billing.manage');
        $this->need($actor, 'coaching.view');
        return [
            'services' => $this->db->all("SELECT uuid, label FROM service_catalog WHERE is_active = 1 AND category = 'ACTIVITE' ORDER BY label"),
            'payers' => $this->db->all('SELECT uuid, name FROM payers WHERE is_active = 1 AND antenne_id = ? ORDER BY name LIMIT 500', [$w['antenne_id']]),
        ];
    }

    /** Brouillon de facture pour une inscription (tarif de la formation). Jamais émis automatiquement. @return string uuid de facture */
    public function bill(Actor $actor, string $registrationUuid, string $serviceUuid, string $payerUuid, Request $request): string
    {
        $this->need($actor, 'billing.manage');
        $this->need($actor, 'coaching.view');
        $r = $this->db->one('SELECT r.*, w.uuid AS workshop_uuid FROM coaching_registrations r JOIN coaching_workshops w ON w.id = r.workshop_id WHERE r.uuid = ?', [$registrationUuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        $w = $this->db->one('SELECT w.*, a.uuid AS antenne_uuid FROM coaching_workshops w JOIN antennes a ON a.id = w.antenne_id WHERE w.id = ?', [$r['workshop_id']]);
        if ($r['status'] !== 'INSCRIT') {
            throw new ValidationException(['registration' => 'Inscription annulée.']);
        }
        if ((int) $w['fee'] <= 0) {
            throw new ValidationException(['fee' => 'Formation gratuite : rien à facturer.']);
        }
        if ($r['invoice_id'] !== null) {
            throw new ValidationException(['invoice' => 'Cette inscription a déjà une facture.']);
        }
        $svc = $this->db->one("SELECT uuid FROM service_catalog WHERE uuid = ? AND is_active = 1 AND category = 'ACTIVITE'", [$serviceUuid]);
        if ($svc === null) {
            throw new ValidationException(['service' => 'Choisissez un service du catalogue de catégorie Activité.']);
        }
        return $this->db->transaction(function () use ($actor, $r, $w, $svc, $payerUuid, $request): string {
            $this->db->one('SELECT id FROM coaching_registrations WHERE id = ? FOR UPDATE', [$r['id']]);
            if ($this->db->value('SELECT invoice_id FROM coaching_registrations WHERE id = ?', [$r['id']]) !== null) {
                throw new ValidationException(['invoice' => 'Cette inscription a déjà une facture.']);
            }
            $inv = $this->billing->createDraft($actor, ['antenne' => $w['antenne_uuid'], 'payer' => $payerUuid], $request);
            $this->billing->addLine($actor, $inv, ['service' => $svc['uuid'], 'qty' => 1, 'unit_price' => (string) $w['fee'], 'description' => mb_substr('Formation parentale — ' . $w['title'], 0, 200)], $request);
            $this->db->update('coaching_registrations', ['invoice_id' => (int) $this->db->value('SELECT id FROM invoices WHERE uuid = ?', [$inv])], ['id' => $r['id']]);
            $this->audit->log('coaching.billed', $actor->id, 'coaching_registration', $r['uuid'], null, ['invoice' => $inv], (int) $r['antenne_id'], $request);
            return $inv;
        });
    }
}
