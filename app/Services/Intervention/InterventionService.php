<?php
declare(strict_types=1);

namespace App\Services\Intervention;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\Portal\NotificationService;

/**
 * Interventions scolaires : établissements partenaires, missions, intervenants, enfants concernés.
 * Moindre privilège : sans `intervention.manage` ni `intervention.validate`, on ne voit que les missions où l'on est intervenant.
 */
final class InterventionService
{
    public const KINDS = ['CRECHE' => 'Crèche / maternelle', 'PRIMAIRE' => 'École primaire', 'SECONDAIRE' => 'Secondaire', 'AUTRE' => 'Autre'];
    public const STATUSES = ['PLANIFIEE' => 'Planifiée', 'REALISEE' => 'Réalisée', 'ANNULEE' => 'Annulée'];

    public function __construct(
        private readonly Database $db,
        private readonly AccessControl $access,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {
    }

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    public function seesAll(Actor $actor): bool
    {
        return $actor->can('intervention.manage') || $actor->can('intervention.validate');
    }

    // ---------- partenaires ----------

    /** @return list<array<string,mixed>> */
    public function partners(Actor $actor): array
    {
        $this->need($actor, 'intervention.view');
        if (!$actor->can('intervention.manage')) {
            return [];
        }
        [$cond, $p] = $actor->scope->sql('p.antenne_id');
        return $this->db->all("SELECT p.uuid, p.name, p.kind, p.city, p.contact_name, p.contact_phone, p.contact_email, p.status, a.name AS antenne_name FROM school_partners p JOIN antennes a ON a.id = p.antenne_id WHERE $cond ORDER BY p.status, p.name LIMIT 300", $p);
    }

    /** @param array<string,mixed> $in */
    public function createPartner(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor, 'intervention.manage');
        $antenne = $this->db->one('SELECT id FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $name = trim((string) ($in['name'] ?? ''));
        $kind = (string) ($in['kind'] ?? '');
        $city = trim((string) ($in['city'] ?? ''));
        $cn = trim((string) ($in['contact_name'] ?? ''));
        $cp = trim((string) ($in['contact_phone'] ?? ''));
        $ce = trim((string) ($in['contact_email'] ?? ''));
        $e = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 160) {
            $e['name'] = 'Nom de 2 à 160 caractères.';
        }
        if (!isset(self::KINDS[$kind])) {
            $e['kind'] = 'Type invalide.';
        }
        if (mb_strlen($city) > 80 || mb_strlen($cn) > 120) {
            $e['city'] = 'Ville 80 et contact 120 caractères maximum.';
        }
        if ($cp !== '' && !preg_match('/^[0-9+() .\-]{6,30}$/', $cp)) {
            $e['contact_phone'] = 'Téléphone invalide.';
        }
        if ($ce !== '' && (!filter_var($ce, FILTER_VALIDATE_EMAIL) || mb_strlen($ce) > 160)) {
            $e['contact_email'] = 'E-mail invalide.';
        }
        if ($e === [] && $this->db->one('SELECT id FROM school_partners WHERE antenne_id = ? AND name = ?', [$antenne['id'], $name]) !== null) {
            $e['name'] = 'Cet établissement existe déjà pour cette antenne.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('school_partners', ['uuid' => $uuid, 'antenne_id' => $antenne['id'], 'name' => $name, 'kind' => $kind, 'city' => $city ?: null, 'contact_name' => $cn ?: null, 'contact_phone' => $cp ?: null, 'contact_email' => $ce ?: null, 'status' => 'ACTIF', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('intervention.partner_created', $actor->id, 'school_partner', $uuid, null, ['name' => $name], (int) $antenne['id'], $request);
        return $uuid;
    }

    public function setPartnerStatus(Actor $actor, string $uuid, bool $active, Request $request): void
    {
        $this->need($actor, 'intervention.manage');
        $p = $this->db->one('SELECT id, antenne_id FROM school_partners WHERE uuid = ?', [$uuid]);
        if ($p === null || !$actor->scope->allows((int) $p['antenne_id'])) {
            throw HttpException::notFound();
        }
        $this->db->update('school_partners', ['status' => $active ? 'ACTIF' : 'INACTIF', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $p['id']]);
        $this->audit->log($active ? 'intervention.partner_activated' : 'intervention.partner_deactivated', $actor->id, 'school_partner', $uuid, null, null, (int) $p['antenne_id'], $request);
    }

    /** @return list<array<string,mixed>> partenaires actifs du périmètre (pour créer une mission) */
    public function activePartners(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('antenne_id');
        return $this->db->all("SELECT uuid, name FROM school_partners WHERE status = 'ACTIF' AND $cond ORDER BY name LIMIT 300", $p);
    }

    // ---------- missions ----------

    /** @return list<array<string,mixed>> */
    public function missions(Actor $actor): array
    {
        $this->need($actor, 'intervention.view');
        [$cond, $p] = $actor->scope->sql('m.antenne_id');
        array_unshift($p, $actor->id);
        $sql = "SELECT m.uuid, m.title, m.mission_date, m.start_time, m.end_time, m.status, p.name AS partner_name, CASE WHEN r.status = 'BROUILLON' AND r.author_id <> ? THEN NULL ELSE r.status END AS report_status
                FROM school_missions m JOIN school_partners p ON p.id = m.partner_id LEFT JOIN school_mission_reports r ON r.mission_id = m.id WHERE $cond";
        if (!$this->seesAll($actor)) {
            $sql .= ' AND EXISTS (SELECT 1 FROM school_mission_staff s WHERE s.mission_id = m.id AND s.user_id = ?)';
            $p[] = $actor->id;
        }
        $rows = $this->db->all($sql . ' ORDER BY m.mission_date DESC, m.start_time DESC LIMIT 300', $p);
        return $rows;
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function createMission(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor, 'intervention.manage');
        $partner = $this->db->one("SELECT id, antenne_id FROM school_partners WHERE uuid = ? AND status = 'ACTIF'", [(string) ($in['partner'] ?? '')]);
        if ($partner === null || !$actor->scope->allows((int) $partner['antenne_id'])) {
            throw new ValidationException(['partner' => 'Établissement partenaire invalide ou hors de votre périmètre.']);
        }
        $title = trim((string) ($in['title'] ?? ''));
        $date = (string) ($in['mission_date'] ?? '');
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        $obj = trim((string) ($in['objective'] ?? ''));
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $e = [];
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $e['title'] = 'Intitulé de 3 à 150 caractères.';
        }
        if ($d === false || $d->format('Y-m-d') !== $date || $date < gmdate('Y-m-d', strtotime('-30 days')) || $date > gmdate('Y-m-d', strtotime('+730 days'))) {
            $e['mission_date'] = 'Date invalide (de -30 jours à +2 ans).';
        }
        if (!preg_match($hm, $start) || !preg_match($hm, $end) || $end <= $start) {
            $e['start_time'] = 'Horaires invalides (HH:MM, fin après début).';
        }
        if (mb_strlen($obj) > 500) {
            $e['objective'] = '500 caractères maximum. Aucun nom d\'enfant ni donnée de santé ici.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('school_missions', ['uuid' => $uuid, 'partner_id' => $partner['id'], 'antenne_id' => $partner['antenne_id'], 'title' => $title, 'mission_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'objective' => $obj ?: null, 'status' => 'PLANIFIEE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('intervention.mission_created', $actor->id, 'school_mission', $uuid, null, ['title' => $title], (int) $partner['antenne_id'], $request);
        return $uuid;
    }

    /** Mission visible de l'acteur (périmètre + intervenant, gestionnaire ou relecteur), sinon 404. @return array<string,mixed> */
    public function mission(Actor $actor, string $uuid): array
    {
        $this->need($actor, 'intervention.view');
        $m = $this->db->one('SELECT m.*, p.name AS partner_name, p.city, p.contact_name, p.contact_phone, p.contact_email, a.name AS antenne_name FROM school_missions m JOIN school_partners p ON p.id = m.partner_id JOIN antennes a ON a.id = m.antenne_id WHERE m.uuid = ?', [$uuid]);
        if ($m === null || !$actor->scope->allows((int) $m['antenne_id']) || !$this->mayAccess($actor, (int) $m['id'])) {
            throw HttpException::notFound();
        }
        return $m;
    }

    public function mayAccess(Actor $actor, int $missionId): bool
    {
        return $this->seesAll($actor) || $this->isStaff($actor->id, $missionId);
    }

    public function isStaff(int $userId, int $missionId): bool
    {
        return $this->db->one('SELECT 1 AS x FROM school_mission_staff WHERE mission_id = ? AND user_id = ?', [$missionId, $userId]) !== null;
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'intervention.manage');
        $m = $this->mission($actor, $uuid);
        if ($m['status'] !== 'PLANIFIEE') {
            throw new ValidationException(['mission' => 'Seule une mission planifiée s\'annule.']);
        }
        $this->db->update('school_missions', ['status' => 'ANNULEE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $m['id']]);
        $this->audit->log('intervention.mission_cancelled', $actor->id, 'school_mission', $uuid, null, null, (int) $m['antenne_id'], $request);
        foreach ($this->staff($m) as $s) {
            $this->notifications->notifyUser((int) $s['id'], 'Interventions scolaires', 'Une mission à laquelle vous étiez affecté(e) a été annulée.', '/interventions/missions/' . $uuid);
        }
    }

    /** Mission réalisée : par un intervenant de la mission (`intervention.report`), à partir de sa date. */
    public function markDone(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'intervention.report');
        $m = $this->mission($actor, $uuid);
        if (!$this->isStaff($actor->id, (int) $m['id'])) {
            throw HttpException::forbidden();
        }
        if ($m['status'] !== 'PLANIFIEE') {
            throw new ValidationException(['mission' => 'Mission non planifiée.']);
        }
        if ($m['mission_date'] > gmdate('Y-m-d')) {
            throw new ValidationException(['mission' => 'Une mission à venir ne peut pas être clôturée.']);
        }
        $this->db->update('school_missions', ['status' => 'REALISEE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $m['id']]);
        $this->audit->log('intervention.mission_done', $actor->id, 'school_mission', $uuid, null, null, (int) $m['antenne_id'], $request);
    }

    // ---------- intervenants et enfants ----------

    /** @return list<array<string,mixed>> */
    public function staff(array $m): array
    {
        return $this->db->all('SELECT u.id, u.uuid, u.display_name FROM school_mission_staff s JOIN users u ON u.id = s.user_id WHERE s.mission_id = ? ORDER BY u.display_name', [$m['id']]);
    }

    /** @return list<array<string,mixed>> */
    public function staffCandidates(array $m): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows((int) $m['antenne_id']) && $this->access->can((int) $u['id'], 'intervention.report')) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    public function assignStaff(Actor $actor, string $missionUuid, string $userUuid, Request $request): void
    {
        $this->need($actor, 'intervention.manage');
        $m = $this->mission($actor, $missionUuid);
        if ($m['status'] !== 'PLANIFIEE') {
            throw new ValidationException(['mission' => 'Mission non planifiée.']);
        }
        $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$userUuid]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $m['antenne_id']) || !$this->access->can((int) $u['id'], 'intervention.report')) {
            throw new ValidationException(['user' => 'Intervenant invalide pour cette antenne.']);
        }
        $this->db->execute('INSERT IGNORE INTO school_mission_staff (mission_id, user_id) VALUES (?, ?)', [$m['id'], $u['id']]);
        $this->audit->log('intervention.staff_assigned', $actor->id, 'school_mission', $missionUuid, null, null, (int) $m['antenne_id'], $request);
        $this->notifications->notifyUser((int) $u['id'], 'Interventions scolaires', 'Vous êtes affecté(e) à une mission en établissement scolaire.', '/interventions/missions/' . $missionUuid);
    }

    /** @return list<array<string,mixed>> */
    public function children(array $m): array
    {
        return $this->db->all('SELECT c.uuid, c.matricule, c.first_name, c.last_name FROM school_mission_children x JOIN children c ON c.id = x.child_id WHERE x.mission_id = ? ORDER BY c.last_name, c.first_name', [$m['id']]);
    }

    /** @return list<array<string,mixed>> */
    public function childCandidates(array $m): array
    {
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.first_name, c.last_name FROM children c WHERE c.current_antenne_id = ? AND c.status = 'INSCRIT'
             AND NOT EXISTS (SELECT 1 FROM school_mission_children x WHERE x.mission_id = ? AND x.child_id = c.id) ORDER BY c.last_name, c.first_name LIMIT 300",
            [$m['antenne_id'], $m['id']]
        );
    }

    public function addChild(Actor $actor, string $missionUuid, string $childUuid, Request $request): void
    {
        $this->need($actor, 'intervention.manage');
        $m = $this->mission($actor, $missionUuid);
        if ($m['status'] !== 'PLANIFIEE') {
            throw new ValidationException(['mission' => 'Mission non planifiée.']);
        }
        $c = $this->db->one('SELECT id, current_antenne_id, status FROM children WHERE uuid = ?', [$childUuid]);
        if ($c === null || (int) $c['current_antenne_id'] !== (int) $m['antenne_id'] || $c['status'] !== 'INSCRIT') {
            throw new ValidationException(['child' => 'Enfant inscrit de cette antenne requis.']);
        }
        $this->db->execute('INSERT IGNORE INTO school_mission_children (mission_id, child_id) VALUES (?, ?)', [$m['id'], $c['id']]);
        $this->audit->log('intervention.child_added', $actor->id, 'school_mission', $missionUuid, null, null, (int) $m['antenne_id'], $request);
    }
}
