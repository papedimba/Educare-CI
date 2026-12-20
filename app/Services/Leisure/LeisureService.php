<?php
declare(strict_types=1);

namespace App\Services\Leisure;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Core\Money;
use App\Services\AuditLogger;
use App\Services\BillingService;
use App\Services\Portal\NotificationService;

/**
 * Loisirs : événements, encadrants, inscriptions, autorisation parentale, présences.
 * Moindre privilège : sans `leisure.manage`, on ne voit que les événements où l'on est encadrant.
 * Un enfant ne peut être déclaré présent que si l'autorisation parentale exigée a été obtenue.
 */
final class LeisureService
{
    public const KINDS = ['SORTIE' => 'Sortie', 'FETE' => 'Fête', 'SPORT' => 'Sport', 'ATELIER' => 'Atelier ludique', 'AUTRE' => 'Autre'];
    public const AUTH = ['EN_ATTENTE' => 'En attente', 'OBTENUE' => 'Obtenue', 'REFUSEE' => 'Refusée'];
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
    public function events(Actor $actor): array
    {
        $this->need($actor, 'leisure.view');
        [$cond, $p] = $actor->scope->sql('e.antenne_id');
        $sql = "SELECT e.uuid, e.title, e.kind, e.event_date, e.start_time, e.end_time, e.capacity, e.fee, e.status, a.name AS antenne_name,
                       (SELECT COUNT(*) FROM leisure_registrations r WHERE r.event_id = e.id AND r.status = 'INSCRIT') AS registered
                FROM leisure_events e JOIN antennes a ON a.id = e.antenne_id WHERE $cond";
        if (!$actor->can('leisure.manage') && !$actor->can('billing.manage')) {
            $sql .= ' AND EXISTS (SELECT 1 FROM leisure_event_staff s WHERE s.event_id = e.id AND s.user_id = ?)';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY e.event_date DESC, e.start_time DESC LIMIT 300', $p);
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor, 'leisure.manage');
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $title = trim((string) ($in['title'] ?? ''));
        $kind = (string) ($in['kind'] ?? '');
        $date = (string) ($in['event_date'] ?? '');
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        $location = trim((string) ($in['location'] ?? ''));
        $desc = trim((string) ($in['description'] ?? ''));
        $feeRaw = trim((string) ($in['fee'] ?? ''));
        $fee = $feeRaw === '' ? 0 : Money::parse($feeRaw);
        $cap = filter_var($in['capacity'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $e = [];
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $e['title'] = 'Titre de 3 à 150 caractères.';
        }
        if (!isset(self::KINDS[$kind])) {
            $e['kind'] = 'Type invalide.';
        }
        if ($d === false || $d->format('Y-m-d') !== $date || $date < gmdate('Y-m-d') || $date > gmdate('Y-m-d', strtotime('+730 days'))) {
            $e['event_date'] = 'Date invalide (aujourd\'hui à +2 ans).';
        }
        if (!preg_match($hm, $start) || !preg_match($hm, $end) || $end <= $start) {
            $e['start_time'] = 'Horaires invalides (HH:MM, fin après début).';
        }
        if ($fee === null) {
            $e['fee'] = 'Tarif : entier en FCFA (vide ou 0 = gratuit).';
        }
        if ($cap === false) {
            $e['capacity'] = 'Capacité de 1 à 500.';
        }
        if (mb_strlen($location) > 150 || mb_strlen($desc) > 500) {
            $e['description'] = 'Lieu 150 et description 500 caractères maximum. Aucun nom d\'enfant ni donnée de santé.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('leisure_events', [
            'uuid' => $uuid, 'antenne_id' => $antenne['id'], 'title' => $title, 'kind' => $kind, 'event_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00',
            'location' => $location === '' ? null : $location, 'description' => $desc === '' ? null : $desc, 'capacity' => $cap, 'fee' => $fee,
            'needs_authorization' => ($in['needs_authorization'] ?? '1') === '0' ? 0 : 1, 'status' => 'PLANIFIE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('leisure.event_created', $actor->id, 'leisure_event', $uuid, null, ['title' => $title], (int) $antenne['id'], $request);
        return $uuid;
    }

    /** Événement visible de l'acteur (périmètre + encadrant ou gestionnaire), sinon 404. @return array<string,mixed> */
    public function event(Actor $actor, string $uuid): array
    {
        $this->need($actor, 'leisure.view');
        $e = $this->db->one('SELECT e.*, a.name AS antenne_name FROM leisure_events e JOIN antennes a ON a.id = e.antenne_id WHERE e.uuid = ?', [$uuid]);
        if ($e === null || !$actor->scope->allows((int) $e['antenne_id']) || !$this->mayAccess($actor, (int) $e['id'])) {
            throw HttpException::notFound();
        }
        return $e;
    }

    private function mayAccess(Actor $actor, int $eventId): bool
    {
        return $actor->can('leisure.manage') || $actor->can('billing.manage') || $this->db->one('SELECT 1 AS x FROM leisure_event_staff WHERE event_id = ? AND user_id = ?', [$eventId, $actor->id]) !== null;
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'leisure.manage');
        $ev = $this->event($actor, $uuid);
        if ($ev['status'] !== 'PLANIFIE') {
            throw new ValidationException(['event' => 'Déjà annulé.']);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM leisure_attendance a JOIN leisure_registrations r ON r.id = a.registration_id WHERE r.event_id = ?', [$ev['id']]) > 0) {
            throw new ValidationException(['event' => 'Un événement dont l\'appel est fait ne s\'annule pas.']);
        }
        $this->db->update('leisure_events', ['status' => 'ANNULE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $ev['id']]);
        $this->audit->log('leisure.event_cancelled', $actor->id, 'leisure_event', $uuid, null, null, (int) $ev['antenne_id'], $request);
        foreach ($this->db->all("SELECT c.id, c.uuid FROM leisure_registrations r JOIN children c ON c.id = r.child_id WHERE r.event_id = ? AND r.status = 'INSCRIT'", [$ev['id']]) as $c) {
            $this->notifications->notifyGuardiansOfChild((int) $c['id'], 'Loisirs', 'Un événement de loisirs auquel votre enfant était inscrit a été annulé.', '/portal/children/' . $c['uuid'] . '/leisure', 'portal.leisure.view');
        }
    }

    // ---------- encadrants ----------

    /** @return list<array<string,mixed>> */
    public function staff(array $ev): array
    {
        return $this->db->all('SELECT u.uuid, u.display_name FROM leisure_event_staff s JOIN users u ON u.id = s.user_id WHERE s.event_id = ? ORDER BY u.display_name', [$ev['id']]);
    }

    /** @return list<array<string,mixed>> */
    public function staffCandidates(array $ev): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows((int) $ev['antenne_id']) && $this->access->can((int) $u['id'], 'leisure.animate')) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    public function assignStaff(Actor $actor, string $eventUuid, string $userUuid, Request $request): void
    {
        $this->need($actor, 'leisure.manage');
        $ev = $this->event($actor, $eventUuid);
        $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$userUuid]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $ev['antenne_id']) || !$this->access->can((int) $u['id'], 'leisure.animate')) {
            throw new ValidationException(['user' => 'Encadrant invalide pour cette antenne.']);
        }
        $this->db->execute('INSERT IGNORE INTO leisure_event_staff (event_id, user_id) VALUES (?, ?)', [$ev['id'], $u['id']]);
        $this->audit->log('leisure.staff_assigned', $actor->id, 'leisure_event', $eventUuid, null, null, (int) $ev['antenne_id'], $request);
    }

    // ---------- inscriptions ----------

    /** @return list<array<string,mixed>> */
    public function registrations(array $ev): array
    {
        return $this->db->all(
            "SELECT r.uuid, r.authorization_status, r.authorization_at, r.registered_via, r.invoice_id, i.uuid AS invoice_uuid, i.status AS invoice_status, a.status AS attendance, c.uuid AS child_uuid, c.matricule, c.first_name, c.last_name
             FROM leisure_registrations r JOIN children c ON c.id = r.child_id LEFT JOIN leisure_attendance a ON a.registration_id = r.id LEFT JOIN invoices i ON i.id = r.invoice_id
             WHERE r.event_id = ? AND r.status = 'INSCRIT' ORDER BY c.last_name, c.first_name",
            [$ev['id']]
        );
    }

    /** @return list<array<string,mixed>> */
    public function childCandidates(array $ev): array
    {
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.first_name, c.last_name FROM children c WHERE c.current_antenne_id = ? AND c.status = 'INSCRIT'
             AND NOT EXISTS (SELECT 1 FROM leisure_registrations r WHERE r.event_id = ? AND r.child_id = c.id AND r.status = 'INSCRIT') ORDER BY c.last_name, c.first_name LIMIT 300",
            [$ev['antenne_id'], $ev['id']]
        );
    }

    public function register(Actor $actor, string $eventUuid, string $childUuid, Request $request): void
    {
        $this->need($actor, 'leisure.manage');
        $this->db->transaction(function () use ($actor, $eventUuid, $childUuid, $request): void {
            $ev = $this->event($actor, $eventUuid);
            $ev = $this->db->one('SELECT * FROM leisure_events WHERE id = ? FOR UPDATE', [$ev['id']]);
            if ($ev['status'] !== 'PLANIFIE') {
                throw new ValidationException(['event' => 'Événement annulé.']);
            }
            if ($ev['event_date'] < gmdate('Y-m-d')) {
                throw new ValidationException(['event' => 'Événement passé.']);
            }
            $c = $this->db->one('SELECT id, uuid, current_antenne_id, status FROM children WHERE uuid = ?', [$childUuid]);
            if ($c === null || (int) $c['current_antenne_id'] !== (int) $ev['antenne_id'] || $c['status'] !== 'INSCRIT') {
                throw new ValidationException(['child' => 'Enfant inscrit de cette antenne requis.']);
            }
            if ($this->db->one("SELECT id FROM leisure_registrations WHERE event_id = ? AND child_id = ? AND status = 'INSCRIT'", [$ev['id'], $c['id']]) !== null) {
                throw new ValidationException(['child' => 'Cet enfant est déjà inscrit.']);
            }
            if ((int) $this->db->value("SELECT COUNT(*) FROM leisure_registrations WHERE event_id = ? AND status = 'INSCRIT'", [$ev['id']]) >= (int) $ev['capacity']) {
                throw new ValidationException(['child' => 'Capacité atteinte.']);
            }
            $uuid = Uuid::v4();
            $this->db->insert('leisure_registrations', ['uuid' => $uuid, 'event_id' => $ev['id'], 'child_id' => $c['id'], 'antenne_id' => $ev['antenne_id'], 'status' => 'INSCRIT', 'active_key' => 1, 'authorization_status' => 'EN_ATTENTE', 'registered_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('leisure.registered', $actor->id, 'leisure_registration', $uuid, null, null, (int) $ev['antenne_id'], $request);
            $this->notifications->notifyGuardiansOfChild((int) $c['id'], 'Loisirs', 'Votre enfant a été inscrit à un événement de loisirs. Consultez votre espace parent.', '/portal/children/' . $c['uuid'] . '/leisure', 'portal.leisure.view');
        });
    }

    /** @return array<string,mixed> */
    private function registration(Actor $actor, string $uuid): array
    {
        $r = $this->db->one('SELECT r.*, e.uuid AS event_uuid, e.status AS event_status, e.event_date, e.needs_authorization FROM leisure_registrations r JOIN leisure_events e ON e.id = r.event_id WHERE r.uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $r;
    }

    public function cancelRegistration(Actor $actor, string $uuid, Request $request): string
    {
        $this->need($actor, 'leisure.manage');
        $r = $this->registration($actor, $uuid);
        if ($r['status'] !== 'INSCRIT') {
            throw new ValidationException(['registration' => 'Déjà annulée.']);
        }
        if ($this->db->one('SELECT 1 AS x FROM leisure_attendance WHERE registration_id = ?', [$r['id']]) !== null) {
            throw new ValidationException(['registration' => 'Appel déjà fait : inscription conservée.']);
        }
        if ($r['invoice_id'] !== null) {
            throw new ValidationException(['registration' => 'Une facture existe : annulez-la par un avoir avant de supprimer l\'inscription.']);
        }
        $this->db->update('leisure_registrations', ['status' => 'ANNULE', 'active_key' => null], ['id' => $r['id']]);
        $this->audit->log('leisure.registration_cancelled', $actor->id, 'leisure_registration', $uuid, null, null, (int) $r['antenne_id'], $request);
        return (string) $r['event_uuid'];
    }

    /** Consigne l'autorisation parentale (obtenue ou refusée) auprès d'un responsable ayant l'autorité parentale. */
    public function authorize(Actor $actor, string $uuid, string $decision, string $guardianLinkUuid, Request $request): string
    {
        $this->need($actor, 'leisure.manage');
        $r = $this->registration($actor, $uuid);
        if ($r['status'] !== 'INSCRIT' || $r['event_status'] !== 'PLANIFIE') {
            throw new ValidationException(['registration' => 'Inscription ou événement non actif.']);
        }
        if (!in_array($decision, ['OBTENUE', 'REFUSEE'], true)) {
            throw new ValidationException(['decision' => 'Décision invalide.']);
        }
        if ($this->db->one('SELECT 1 AS x FROM leisure_attendance WHERE registration_id = ?', [$r['id']]) !== null) {
            throw new ValidationException(['registration' => 'Appel déjà fait.']);
        }
        $link = $this->db->one('SELECT id FROM child_guardians WHERE uuid = ? AND child_id = ? AND valid_to IS NULL AND has_parental_authority = 1', [$guardianLinkUuid, $r['child_id']]);
        if ($link === null) {
            throw new ValidationException(['guardian' => 'Responsable avec autorité parentale requis pour cet enfant.']);
        }
        $this->db->update('leisure_registrations', ['authorization_status' => $decision, 'authorization_link_id' => $link['id'], 'authorization_by' => $actor->id, 'authorization_at' => gmdate('Y-m-d H:i:s')], ['id' => $r['id']]);
        $this->audit->log('leisure.authorization_' . strtolower($decision), $actor->id, 'leisure_registration', $uuid, ['status' => $r['authorization_status']], ['status' => $decision], (int) $r['antenne_id'], $request);
        return (string) $r['event_uuid'];
    }

    /** Responsables pouvant autoriser, par enfant (uuid de lien). @return array<string,list<array<string,mixed>>> */
    public function guardiansByChild(array $registrations): array
    {
        $out = [];
        foreach ($registrations as $r) {
            $out[(string) $r['child_uuid']] = $this->db->all(
                'SELECT cg.uuid, g.first_name, g.last_name, cg.relationship FROM child_guardians cg JOIN guardians g ON g.id = cg.guardian_id JOIN children c ON c.id = cg.child_id
                 WHERE c.uuid = ? AND cg.valid_to IS NULL AND cg.has_parental_authority = 1 ORDER BY g.last_name',
                [$r['child_uuid']]
            );
        }
        return $out;
    }

    // ---------- appel ----------

    /** @param array<string,mixed> $statuses uuid d'inscription => statut */
    public function record(Actor $actor, string $eventUuid, array $statuses, Request $request): int
    {
        $this->need($actor, 'leisure.animate');
        $ev = $this->event($actor, $eventUuid);
        if ($ev['status'] !== 'PLANIFIE') {
            throw new ValidationException(['event' => 'Événement annulé.']);
        }
        if ($ev['event_date'] > gmdate('Y-m-d')) {
            throw new ValidationException(['event' => 'On ne fait pas l\'appel d\'un événement à venir.']);
        }
        $n = 0;
        $this->db->transaction(function () use ($actor, $ev, $statuses, &$n): void {
            foreach ($statuses as $ru => $st) {
                if ($st === '' || $st === null) {
                    continue;
                }
                if (!isset(self::ATTENDANCE[(string) $st])) {
                    throw new ValidationException(['status' => 'Statut invalide.']);
                }
                $r = $this->db->one("SELECT id, authorization_status FROM leisure_registrations WHERE uuid = ? AND event_id = ? AND status = 'INSCRIT'", [(string) $ru, $ev['id']]);
                if ($r === null) {
                    throw new ValidationException(['status' => 'Inscription inconnue pour cet événement.']);
                }
                if ($st === 'PRESENT' && (int) $ev['needs_authorization'] === 1 && $r['authorization_status'] !== 'OBTENUE') {
                    throw new ValidationException(['status' => 'Présence refusée : autorisation parentale non obtenue.']);
                }
                $this->db->execute('INSERT INTO leisure_attendance (registration_id, status, recorded_by, recorded_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)', [$r['id'], (string) $st, $actor->id, gmdate('Y-m-d H:i:s')]);
                $n++;
            }
        });
        $this->audit->log('leisure.attendance_recorded', $actor->id, 'leisure_event', $eventUuid, null, ['count' => $n], (int) $ev['antenne_id'], $request);
        return $n;
    }

    // ---------- inscription par les parents (portail) ----------

    /** Événements ouverts aux inscriptions pour un enfant (même antenne, à venir, non complets, pas déjà inscrit). @return list<array<string,mixed>> */
    public function openForChild(int $childId, int $antenneId): array
    {
        return $this->db->all(
            "SELECT e.uuid, e.title, e.kind, e.event_date, e.start_time, e.end_time, e.location, e.description, e.fee, e.needs_authorization
             FROM leisure_events e WHERE e.antenne_id = ? AND e.status = 'PLANIFIE' AND e.event_date >= ?
               AND (SELECT COUNT(*) FROM leisure_registrations r WHERE r.event_id = e.id AND r.status = 'INSCRIT') < e.capacity
               AND NOT EXISTS (SELECT 1 FROM leisure_registrations r WHERE r.event_id = e.id AND r.child_id = ? AND r.status = 'INSCRIT')
             ORDER BY e.event_date, e.start_time LIMIT 30",
            [$antenneId, gmdate('Y-m-d'), $childId]
        );
    }

    /**
     * Inscription par un responsable ayant l'autorité parentale (droit `portal.leisure.register`, vérifié par PortalAccess).
     * L'inscription vaut autorisation parentale : elle est consignée au nom de ce responsable.
     *
     * @param array<string,mixed> $link lien portail (link_id, child_id, current_antenne_id, uuid)
     */
    public function registerFromPortal(array $link, int $userId, string $eventUuid, Request $request): void
    {
        $this->db->transaction(function () use ($link, $userId, $eventUuid, $request): void {
            $ev = $this->db->one('SELECT * FROM leisure_events WHERE uuid = ? FOR UPDATE', [$eventUuid]);
            if ($ev === null || (int) $ev['antenne_id'] !== (int) $link['current_antenne_id']) {
                throw HttpException::notFound();
            }
            if ((int) $link['has_parental_authority'] !== 1) {
                throw HttpException::forbidden();
            }
            if ($ev['status'] !== 'PLANIFIE' || $ev['event_date'] < gmdate('Y-m-d')) {
                throw new ValidationException(['event' => 'Cet événement n\'est plus ouvert aux inscriptions.']);
            }
            if ($link['status'] !== 'INSCRIT') {
                throw new ValidationException(['child' => 'Enfant non inscrit à l\'établissement.']);
            }
            if ($this->db->one("SELECT id FROM leisure_registrations WHERE event_id = ? AND child_id = ? AND status = 'INSCRIT'", [$ev['id'], $link['child_id']]) !== null) {
                throw new ValidationException(['child' => 'Votre enfant est déjà inscrit.']);
            }
            if ((int) $this->db->value("SELECT COUNT(*) FROM leisure_registrations WHERE event_id = ? AND status = 'INSCRIT'", [$ev['id']]) >= (int) $ev['capacity']) {
                throw new ValidationException(['event' => 'Événement complet.']);
            }
            $now = gmdate('Y-m-d H:i:s');
            $uuid = Uuid::v4();
            $this->db->insert('leisure_registrations', [
                'uuid' => $uuid, 'event_id' => $ev['id'], 'child_id' => $link['child_id'], 'antenne_id' => $ev['antenne_id'], 'status' => 'INSCRIT', 'active_key' => 1,
                'authorization_status' => 'OBTENUE', 'authorization_link_id' => $link['link_id'], 'authorization_by' => $userId, 'authorization_at' => $now,
                'registered_by' => $userId, 'registered_via' => 'PORTAL', 'created_at' => $now,
            ]);
            $this->audit->log('leisure.registered_portal', $userId, 'leisure_registration', $uuid, null, null, (int) $ev['antenne_id'], $request);
            $this->notifications->notifyPermissionHolders('leisure.manage', (int) $ev['antenne_id'], 'Loisirs', 'Un parent a inscrit son enfant à un événement de loisirs.', '/leisure/events/' . $ev['uuid'], $userId);
        });
    }

    /** Annulation par le parent de sa propre inscription (avant l'événement, sans appel ni facture). */
    public function cancelFromPortal(array $link, int $userId, string $registrationUuid, Request $request): void
    {
        $r = $this->db->one(
            'SELECT r.*, e.event_date, e.uuid AS event_uuid FROM leisure_registrations r JOIN leisure_events e ON e.id = r.event_id WHERE r.uuid = ? AND r.child_id = ?',
            [$registrationUuid, $link['child_id']]
        );
        if ($r === null) {
            throw HttpException::notFound();
        }
        if ((int) $link['has_parental_authority'] !== 1) {
            throw HttpException::forbidden();
        }
        if ($r['status'] !== 'INSCRIT') {
            throw new ValidationException(['registration' => 'Déjà annulée.']);
        }
        if ($r['event_date'] < gmdate('Y-m-d') || $r['invoice_id'] !== null || $this->db->one('SELECT 1 AS x FROM leisure_attendance WHERE registration_id = ?', [$r['id']]) !== null) {
            throw new ValidationException(['registration' => 'Annulation impossible en ligne : contactez l\'établissement.']);
        }
        $this->db->update('leisure_registrations', ['status' => 'ANNULE', 'active_key' => null], ['id' => $r['id']]);
        $this->audit->log('leisure.registration_cancelled_portal', $userId, 'leisure_registration', $registrationUuid, null, null, (int) $r['antenne_id'], $request);
        $this->notifications->notifyPermissionHolders('leisure.manage', (int) $r['antenne_id'], 'Loisirs', 'Un parent a annulé l\'inscription de son enfant à un événement de loisirs.', '/leisure/events/' . $r['event_uuid'], $userId);
    }

    // ---------- facturation (brouillons uniquement) ----------

    /** @return array{services:list<array<string,mixed>>,payers:list<array<string,mixed>>} */
    public function billingOptions(Actor $actor, array $ev): array
    {
        $this->need($actor, 'billing.manage');
        $this->need($actor, 'leisure.view');
        return [
            'services' => $this->db->all("SELECT uuid, label FROM service_catalog WHERE is_active = 1 AND category = 'ACTIVITE' ORDER BY label"),
            'payers' => $this->db->all('SELECT uuid, name FROM payers WHERE is_active = 1 AND antenne_id = ? ORDER BY name LIMIT 500', [$ev['antenne_id']]),
        ];
    }

    /** Brouillon de facture pour une inscription (tarif de l'événement). Jamais émis automatiquement. @return string uuid de facture */
    public function bill(Actor $actor, string $registrationUuid, string $serviceUuid, string $payerUuid, Request $request): string
    {
        $this->need($actor, 'billing.manage');
        $this->need($actor, 'leisure.view');
        $r = $this->registration($actor, $registrationUuid);
        $ev = $this->db->one('SELECT e.*, a.uuid AS antenne_uuid FROM leisure_events e JOIN antennes a ON a.id = e.antenne_id WHERE e.id = ?', [$r['event_id']]);
        if ($r['status'] !== 'INSCRIT') {
            throw new ValidationException(['registration' => 'Inscription annulée.']);
        }
        if ((int) $ev['fee'] <= 0) {
            throw new ValidationException(['fee' => 'Événement gratuit : rien à facturer.']);
        }
        if ($r['invoice_id'] !== null) {
            throw new ValidationException(['invoice' => 'Cette inscription a déjà une facture.']);
        }
        $svc = $this->db->one("SELECT uuid FROM service_catalog WHERE uuid = ? AND is_active = 1 AND category = 'ACTIVITE'", [$serviceUuid]);
        if ($svc === null) {
            throw new ValidationException(['service' => 'Choisissez un service du catalogue de catégorie Activité.']);
        }
        $child = $this->db->one('SELECT uuid FROM children WHERE id = ?', [$r['child_id']]);
        return $this->db->transaction(function () use ($actor, $r, $ev, $svc, $child, $payerUuid, $request): string {
            $this->db->one('SELECT id FROM leisure_registrations WHERE id = ? FOR UPDATE', [$r['id']]);
            if ($this->db->value('SELECT invoice_id FROM leisure_registrations WHERE id = ?', [$r['id']]) !== null) {
                throw new ValidationException(['invoice' => 'Cette inscription a déjà une facture.']);
            }
            $inv = $this->billing->createDraft($actor, ['antenne' => $ev['antenne_uuid'], 'payer' => $payerUuid], $request);
            $this->billing->addLine($actor, $inv, ['service' => $svc['uuid'], 'qty' => 1, 'unit_price' => (string) $ev['fee'], 'child' => $child['uuid'], 'description' => mb_substr('Loisirs — ' . $ev['title'], 0, 200)], $request);
            $invId = (int) $this->db->value('SELECT id FROM invoices WHERE uuid = ?', [$inv]);
            $this->db->update('leisure_registrations', ['invoice_id' => $invId], ['id' => $r['id']]);
            $this->audit->log('leisure.billed', $actor->id, 'leisure_registration', $r['uuid'], null, ['invoice' => $inv], (int) $r['antenne_id'], $request);
            return $inv;
        });
    }
}
