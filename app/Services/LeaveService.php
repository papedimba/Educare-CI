<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\UserRepository;

/** Congés / formations / absences du personnel. Aucun motif libre : un motif de santé du personnel est une donnée sensible. */
final class LeaveService
{
    public const KINDS = ['CONGE' => 'Congé', 'FORMATION' => 'Formation', 'ABSENCE' => 'Absence'];
    public const STATUSES = ['DEMANDE' => 'En attente', 'APPROUVE' => 'Approuvé', 'REFUSE' => 'Refusé', 'ANNULE' => 'Annulé'];

    public function __construct(private readonly Database $db, private readonly UserRepository $users, private readonly AuditLogger $audit)
    {
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function request(Actor $actor, array $in, Request $request): string
    {
        $errors = [];
        $from = $this->date((string) ($in['from_date'] ?? ''));
        $to = $this->date((string) ($in['to_date'] ?? ''));
        $kind = (string) ($in['kind'] ?? '');
        if ($from === null || $to === null) {
            $errors['from_date'] = 'Dates invalides.';
        } elseif ($to < $from || strtotime($to) - strtotime($from) > 366 * 86400) {
            $errors['to_date'] = 'La fin doit suivre le début (366 jours max).';
        } elseif ($to < gmdate('Y-m-d')) {
            $errors['from_date'] = 'Impossible de demander un congé entièrement passé.';
        }
        if (!isset(self::KINDS[$kind])) {
            $errors['kind'] = 'Type invalide.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $from, $to, $kind, $uuid, $request): void {
            $this->db->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$actor->id]);
            if ((int) $this->db->value(
                "SELECT COUNT(*) FROM staff_leaves WHERE user_id = ? AND status IN ('DEMANDE','APPROUVE') AND from_date <= ? AND to_date >= ?",
                [$actor->id, $to, $from]
            ) > 0) {
                throw new ValidationException(['from_date' => 'Une demande ou un congé existe déjà sur cette période.']);
            }
            $this->db->insert('staff_leaves', ['uuid' => $uuid, 'user_id' => $actor->id, 'from_date' => $from, 'to_date' => $to, 'kind' => $kind, 'status' => 'DEMANDE', 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('leave.requested', $actor->id, 'staff_leave', $uuid, null, ['from' => $from, 'to' => $to, 'kind' => $kind], null, $request);
        });
        return $uuid;
    }

    /** @return list<array<string,mixed>> */
    public function mine(Actor $actor): array
    {
        return $this->db->all('SELECT * FROM staff_leaves WHERE user_id = ? ORDER BY from_date DESC LIMIT 100', [$actor->id]);
    }

    /** Demandes visibles pour décision : utilisateurs du périmètre du décideur, hors ses propres demandes. @return list<array<string,mixed>> */
    public function pending(Actor $actor): array
    {
        $rows = $this->db->all(
            "SELECT l.*, u.display_name FROM staff_leaves l JOIN users u ON u.id = l.user_id WHERE l.status = 'DEMANDE' AND l.user_id <> ? ORDER BY l.from_date LIMIT 200",
            [$actor->id]
        );
        return array_values(array_filter($rows, fn (array $l): bool => $this->users->isVisible((int) $l['user_id'], $actor->scope)));
    }

    /** @return list<array<string,mixed>> séances planifiées touchées par un congé */
    public function impactedSessions(array $leave): array
    {
        return $this->db->all(
            "SELECT s.uuid, s.starts_at, s.ends_at, s.specialty FROM therapy_sessions s
             WHERE s.therapist_id = ? AND s.status = 'PLANIFIEE' AND s.starts_at < DATE_ADD(?, INTERVAL 1 DAY) AND s.ends_at > ? ORDER BY s.starts_at",
            [$leave['user_id'], $leave['to_date'], $leave['from_date']]
        );
    }

    /** @return array<string,mixed> */
    public function find(Actor $actor, string $uuid): array
    {
        $l = $this->db->one('SELECT l.*, u.display_name FROM staff_leaves l JOIN users u ON u.id = l.user_id WHERE l.uuid = ?', [$uuid]);
        if ($l === null) {
            throw HttpException::notFound();
        }
        $own = (int) $l['user_id'] === $actor->id;
        if (!$own && !($actor->can('leaves.manage') && $this->users->isVisible((int) $l['user_id'], $actor->scope))) {
            throw HttpException::notFound();
        }
        $l['impacted'] = $this->impactedSessions($l);
        return $l;
    }

    public function decide(Actor $actor, string $uuid, bool $approve, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $uuid, $approve, $request): void {
            $l = $this->find($actor, $uuid);
            if (!$actor->can('leaves.manage') || (int) $l['user_id'] === $actor->id) {
                throw HttpException::forbidden(); // on ne décide jamais sa propre demande
            }
            $this->db->one('SELECT id FROM users WHERE id = ? FOR UPDATE', [$l['user_id']]);
            $cur = $this->db->one('SELECT status FROM staff_leaves WHERE id = ? FOR UPDATE', [$l['id']]);
            if ($cur['status'] !== 'DEMANDE') {
                throw new ValidationException(['leave' => 'Cette demande a déjà été traitée.']);
            }
            $status = $approve ? 'APPROUVE' : 'REFUSE';
            $this->db->update('staff_leaves', ['status' => $status, 'decided_by' => $actor->id, 'decided_at' => gmdate('Y-m-d H:i:s')], ['id' => $l['id']]);
            $this->audit->log('leave.' . strtolower($status), $actor->id, 'staff_leave', $uuid, ['status' => 'DEMANDE'], ['status' => $status], null, $request);
        });
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        $l = $this->db->one('SELECT * FROM staff_leaves WHERE uuid = ? AND user_id = ?', [$uuid, $actor->id]);
        if ($l === null) {
            throw HttpException::notFound();
        }
        if (!in_array($l['status'], ['DEMANDE', 'APPROUVE'], true) || $l['to_date'] < gmdate('Y-m-d')) {
            throw new ValidationException(['leave' => 'Cette demande ne peut plus être annulée.']);
        }
        $this->db->update('staff_leaves', ['status' => 'ANNULE'], ['id' => $l['id']]);
        $this->audit->log('leave.cancelled', $actor->id, 'staff_leave', $uuid, ['status' => $l['status']], ['status' => 'ANNULE'], null, $request);
    }

    private function date(string $d): ?string
    {
        $o = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        return $o !== false && $o->format('Y-m-d') === $d ? $d : null;
    }
}
