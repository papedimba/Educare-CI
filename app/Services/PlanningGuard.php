<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Time;
use App\Exceptions\ValidationException;

/**
 * Contrôle unique de disponibilité (séances, rendez-vous, congés approuvés) pour un créneau UTC.
 * À appeler DANS une transaction, après avoir pris les verrous ordonnés (utilisateurs -> salles -> enfants).
 */
final class PlanningGuard
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param list<int> $userIds professionnels concernés
     * @param list<int> $childIds
     * @param array{session?:int,appointment?:int} $exclude
     */
    public function assertFree(array $userIds, ?int $roomId, array $childIds, string $start, string $end, array $exclude = []): void
    {
        $exS = (int) ($exclude['session'] ?? 0);
        $exA = (int) ($exclude['appointment'] ?? 0);
        $sOverlap = "s.status <> 'ANNULEE' AND s.starts_at < ? AND s.ends_at > ? AND s.id <> ?";
        $aOverlap = "a.status IN ('CONFIRME','DEMANDE') AND a.starts_at < ? AND a.ends_at > ? AND a.id <> ?";
        $startDate = substr($start, 0, 10);
        $endDate = substr($end, 0, 10);

        foreach ($userIds as $uid) {
            $busy = $this->db->one("SELECT s.starts_at, s.ends_at FROM therapy_sessions s WHERE s.therapist_id = ? AND $sOverlap ORDER BY s.starts_at LIMIT 1", [$uid, $end, $start, $exS]);
            if ($busy !== null) {
                throw new ValidationException(['starts_at' => 'Conflit : ' . $this->name($uid) . ' a déjà une séance ' . $this->slot($busy) . '.']);
            }
            $busy = $this->db->one("SELECT a.starts_at, a.ends_at FROM appointments a JOIN appointment_participants p ON p.appointment_id = a.id WHERE p.user_id = ? AND $aOverlap ORDER BY a.starts_at LIMIT 1", [$uid, $end, $start, $exA]);
            if ($busy !== null) {
                throw new ValidationException(['starts_at' => 'Conflit : ' . $this->name($uid) . ' a déjà un rendez-vous ' . $this->slot($busy) . '.']);
            }
            if ((int) $this->db->value("SELECT COUNT(*) FROM staff_leaves WHERE user_id = ? AND status = 'APPROUVE' AND from_date <= ? AND to_date >= ?", [$uid, $endDate, $startDate]) > 0) {
                throw new ValidationException(['starts_at' => 'Conflit : ' . $this->name($uid) . ' est en congé ou absent sur ce créneau.']);
            }
        }
        if ($roomId !== null) {
            if ((int) $this->db->value("SELECT COUNT(*) FROM therapy_sessions s WHERE s.room_id = ? AND $sOverlap", [$roomId, $end, $start, $exS]) > 0
                || (int) $this->db->value("SELECT COUNT(*) FROM appointments a WHERE a.room_id = ? AND $aOverlap", [$roomId, $end, $start, $exA]) > 0) {
                throw new ValidationException(['room' => 'Conflit : la salle est déjà occupée sur ce créneau.']);
            }
        }
        if ($childIds !== []) {
            $in = implode(',', array_fill(0, count($childIds), '?'));
            if ((int) $this->db->value(
                "SELECT COUNT(*) FROM therapy_sessions s JOIN session_participants p ON p.session_id = s.id WHERE p.child_id IN ($in) AND $sOverlap",
                array_merge($childIds, [$end, $start, $exS])
            ) > 0) {
                throw new ValidationException(['children' => 'Conflit : l\'un des enfants a déjà une séance sur ce créneau.']);
            }
            if ((int) $this->db->value(
                "SELECT COUNT(*) FROM appointments a WHERE a.child_id IN ($in) AND $aOverlap",
                array_merge($childIds, [$end, $start, $exA])
            ) > 0) {
                throw new ValidationException(['children' => 'Conflit : l\'un des enfants a déjà un rendez-vous sur ce créneau.']);
            }
        }
    }

    private function name(int $userId): string
    {
        return (string) $this->db->value('SELECT display_name FROM users WHERE id = ?', [$userId]);
    }

    /** Créneau occupé, en heure d'Abidjan. @param array<string,mixed> $row */
    private function slot(array $row): string
    {
        $from = new \DateTimeImmutable(Time::local((string) $row['starts_at']));
        $to = new \DateTimeImmutable(Time::local((string) $row['ends_at']));
        return 'le ' . $from->format('d/m/Y') . ' de ' . $from->format('H:i') . ' à ' . $to->format('H:i');
    }
}
