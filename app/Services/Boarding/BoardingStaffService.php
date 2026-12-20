<?php
declare(strict_types=1);

namespace App\Services\Boarding;

use App\Core\Request;
use App\Core\Database;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;

/** Personnel d'internat : planning (jour/nuit) et pointage. Un agent n'est planifiable que s'il détient `boarding.log` dans l'antenne. */
final class BoardingStaffService
{
    public const TYPES = ['JOUR' => 'Jour', 'NUIT' => 'Nuit'];
    public const STATUSES = ['PREVU' => 'Prévu', 'PRESENT' => 'Présent', 'ABSENT' => 'Absent'];

    public function __construct(private readonly Database $db, private readonly AccessControl $access, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array<string,mixed>> */
    public function shifts(Actor $actor, string $from, string $to): array
    {
        $this->need($actor);
        [$cond, $p] = $actor->scope->sql('s.antenne_id');
        return $this->db->all(
            "SELECT s.uuid, s.shift_date, s.shift_type, s.status, u.display_name, a.name AS antenne_name FROM boarding_staff_shifts s
             JOIN users u ON u.id = s.user_id JOIN antennes a ON a.id = s.antenne_id WHERE $cond AND s.shift_date BETWEEN ? AND ? ORDER BY s.shift_date, s.shift_type, u.display_name LIMIT 500",
            array_merge($p, [$from, $to])
        );
    }

    /** @return list<array<string,mixed>> agents planifiables par antenne : ['antenne'=>..., 'users'=>[...]] */
    public function candidates(Actor $actor): array
    {
        $this->need($actor);
        [$cond, $p] = $actor->scope->sql('a.id');
        $out = [];
        foreach ($this->db->all("SELECT a.id, a.uuid, a.name FROM antennes a WHERE a.is_active = 1 AND $cond ORDER BY a.name", $p) as $a) {
            $users = [];
            foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
                if ($this->access->scopeFor((int) $u['id'])->allows((int) $a['id']) && $this->access->can((int) $u['id'], 'boarding.log')) {
                    $users[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
                }
            }
            $out[] = ['antenne' => ['uuid' => $a['uuid'], 'name' => $a['name']], 'users' => $users];
        }
        return $out;
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function assign(Actor $actor, array $in, Request $request): string
    {
        $this->need($actor);
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [(string) ($in['user'] ?? '')]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $antenne['id']) || !$this->access->can((int) $u['id'], 'boarding.log')) {
            throw new ValidationException(['user' => 'Agent invalide : il doit être rattaché à l\'antenne et habilité à l\'internat.']);
        }
        $type = (string) ($in['shift_type'] ?? '');
        if (!isset(self::TYPES[$type])) {
            throw new ValidationException(['shift_type' => 'Poste invalide.']);
        }
        $date = (string) ($in['shift_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date || $date < gmdate('Y-m-d', strtotime('-7 days')) || $date > gmdate('Y-m-d', strtotime('+90 days'))) {
            throw new ValidationException(['shift_date' => 'Date invalide (de -7 à +90 jours).']);
        }
        if ($this->db->one('SELECT id FROM boarding_staff_shifts WHERE user_id = ? AND shift_date = ? AND shift_type = ?', [$u['id'], $date, $type]) !== null) {
            throw new ValidationException(['user' => 'Cet agent est déjà planifié sur ce poste.']);
        }
        $uuid = Uuid::v4();
        $this->db->insert('boarding_staff_shifts', ['uuid' => $uuid, 'user_id' => $u['id'], 'antenne_id' => $antenne['id'], 'shift_date' => $date, 'shift_type' => $type, 'status' => 'PREVU', 'recorded_by' => $actor->id, 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('boarding.shift_planned', $actor->id, 'boarding_shift', $uuid, null, ['date' => $date, 'type' => $type], (int) $antenne['id'], $request);
        return $uuid;
    }

    /** Pointage : présent ou absent seulement pour un poste du jour ou passé. */
    public function setStatus(Actor $actor, string $uuid, string $status, Request $request): void
    {
        $this->need($actor);
        $s = $this->shift($actor, $uuid);
        if (!isset(self::STATUSES[$status])) {
            throw new ValidationException(['status' => 'Statut invalide.']);
        }
        if ($status !== 'PREVU' && $s['shift_date'] > gmdate('Y-m-d')) {
            throw new ValidationException(['status' => 'On ne pointe pas un poste futur.']);
        }
        $this->db->update('boarding_staff_shifts', ['status' => $status, 'recorded_by' => $actor->id, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $s['id']]);
        $this->audit->log('boarding.shift_recorded', $actor->id, 'boarding_shift', $uuid, ['status' => $s['status']], ['status' => $status], (int) $s['antenne_id'], $request);
    }

    /** Retrait d'un poste prévu et non pointé. */
    public function remove(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor);
        $s = $this->shift($actor, $uuid);
        if ($s['status'] !== 'PREVU') {
            throw new ValidationException(['status' => 'Un poste déjà pointé ne se supprime pas.']);
        }
        $this->db->execute('DELETE FROM boarding_staff_shifts WHERE id = ?', [$s['id']]);
        $this->audit->log('boarding.shift_removed', $actor->id, 'boarding_shift', $uuid, ['date' => $s['shift_date']], null, (int) $s['antenne_id'], $request);
    }

    private function need(Actor $actor): void
    {
        if (!$actor->can('boarding.staff')) {
            throw HttpException::forbidden();
        }
    }

    /** @return array<string,mixed> */
    private function shift(Actor $actor, string $uuid): array
    {
        $s = $this->db->one('SELECT * FROM boarding_staff_shifts WHERE uuid = ?', [$uuid]);
        if ($s === null || !$actor->scope->allows((int) $s['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $s;
    }
}
