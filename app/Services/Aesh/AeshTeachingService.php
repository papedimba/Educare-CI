<?php
declare(strict_types=1);

namespace App\Services\Aesh;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;

/** Cours, emploi du temps et présences de la formation AESH. */
final class AeshTeachingService
{
    public const ATTENDANCE = ['PRESENT' => 'Présent', 'ABSENT' => 'Absent', 'EXCUSE' => 'Excusé'];

    public function __construct(private readonly Database $db, private readonly AccessControl $access, private readonly AuditLogger $audit, private readonly AeshService $aesh)
    {
    }

    /** @return list<array<string,mixed>> */
    public function courses(array $cohort): array
    {
        return $this->db->all('SELECT c.uuid, c.title, c.hours, u.display_name AS trainer FROM aesh_courses c LEFT JOIN users u ON u.id = c.trainer_id WHERE c.cohort_id = ? ORDER BY c.title', [$cohort['id']]);
    }

    /** Formateurs possibles : personnel actif habilité `aesh.teach`, rattaché à l'antenne. @return list<array<string,mixed>> */
    public function trainers(array $cohort): array
    {
        $out = [];
        foreach ($this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500") as $u) {
            if ($this->access->scopeFor((int) $u['id'])->allows((int) $cohort['antenne_id']) && $this->access->can((int) $u['id'], 'aesh.teach')) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    /** @param array<string,mixed> $in */
    public function addCourse(Actor $actor, string $cohortUuid, array $in, Request $request): void
    {
        AeshService::need($actor, 'aesh.manage');
        $cohort = $this->aesh->cohort($actor, $cohortUuid);
        $this->open($cohort);
        $title = trim((string) ($in['title'] ?? ''));
        $hours = filter_var($in['hours'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 500]]);
        $e = [];
        if (mb_strlen($title) < 2 || mb_strlen($title) > 150) {
            $e['title'] = 'Intitulé de 2 à 150 caractères.';
        } elseif ($this->db->one('SELECT id FROM aesh_courses WHERE cohort_id = ? AND title = ?', [$cohort['id'], $title]) !== null) {
            $e['title'] = 'Ce cours existe déjà dans la vague.';
        }
        if ($hours === false) {
            $e['hours'] = 'Volume horaire de 1 à 500 h.';
        }
        $trainer = null;
        if (($in['trainer'] ?? '') !== '') {
            $trainer = $this->trainerId($cohort, (string) $in['trainer']);
            if ($trainer === null) {
                $e['trainer'] = 'Formateur invalide pour cette antenne.';
            }
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->insert('aesh_courses', ['uuid' => $uuid, 'cohort_id' => $cohort['id'], 'antenne_id' => $cohort['antenne_id'], 'title' => $title, 'hours' => $hours, 'trainer_id' => $trainer, 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('aesh.course_added', $actor->id, 'aesh_course', $uuid, null, ['title' => $title], (int) $cohort['antenne_id'], $request);
    }

    /** @return list<array<string,mixed>> */
    public function sessions(array $cohort): array
    {
        return $this->db->all(
            "SELECT s.uuid, s.session_date, s.start_time, s.end_time, s.room, s.status, c.title AS course,
                    (SELECT COUNT(*) FROM aesh_attendance a WHERE a.session_id = s.id) AS recorded
             FROM aesh_sessions s LEFT JOIN aesh_courses c ON c.id = s.course_id WHERE s.cohort_id = ? ORDER BY s.session_date DESC, s.start_time DESC LIMIT 200",
            [$cohort['id']]
        );
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function addSession(Actor $actor, string $cohortUuid, array $in, Request $request): string
    {
        AeshService::need($actor, 'aesh.manage');
        $cohort = $this->aesh->cohort($actor, $cohortUuid);
        $this->open($cohort);
        $date = (string) ($in['session_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        $room = trim((string) ($in['room'] ?? ''));
        $e = [];
        if ($d === false || $d->format('Y-m-d') !== $date || $date < $cohort['start_date'] || $date > $cohort['end_date']) {
            $e['session_date'] = 'Date invalide ou hors des dates de la vague.';
        }
        $hm = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (!preg_match($hm, $start) || !preg_match($hm, $end) || $end <= $start) {
            $e['start_time'] = 'Horaires invalides (HH:MM, fin après début).';
        }
        if (mb_strlen($room) > 80) {
            $e['room'] = '80 caractères maximum.';
        }
        $courseId = null;
        if (($in['course'] ?? '') !== '') {
            $c = $this->db->one('SELECT id FROM aesh_courses WHERE uuid = ? AND cohort_id = ?', [(string) $in['course'], $cohort['id']]);
            if ($c === null) {
                $e['course'] = 'Cours inconnu dans cette vague.';
            }
            $courseId = $c['id'] ?? null;
        }
        if ($e === [] && $this->db->one("SELECT id FROM aesh_sessions WHERE cohort_id = ? AND session_date = ? AND status = 'PLANIFIEE' AND start_time < ? AND end_time > ?", [$cohort['id'], $date, $end . ':00', $start . ':00']) !== null) {
            $e['start_time'] = 'Une autre séance de cette vague chevauche ce créneau.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->insert('aesh_sessions', ['uuid' => $uuid, 'cohort_id' => $cohort['id'], 'antenne_id' => $cohort['antenne_id'], 'course_id' => $courseId, 'session_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'room' => $room === '' ? null : $room, 'status' => 'PLANIFIEE', 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('aesh.session_added', $actor->id, 'aesh_session', $uuid, null, ['date' => $date], (int) $cohort['antenne_id'], $request);
        return $uuid;
    }

    /** @return array<string,mixed> */
    public function session(Actor $actor, string $uuid): array
    {
        AeshService::need($actor, 'aesh.view');
        $s = $this->db->one('SELECT s.*, c.uuid AS cohort_uuid, c.name AS cohort_name, k.title AS course FROM aesh_sessions s JOIN aesh_cohorts c ON c.id = s.cohort_id LEFT JOIN aesh_courses k ON k.id = s.course_id WHERE s.uuid = ?', [$uuid]);
        if ($s === null || !$actor->scope->allows((int) $s['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $s;
    }

    public function cancelSession(Actor $actor, string $uuid, Request $request): void
    {
        AeshService::need($actor, 'aesh.manage');
        $s = $this->session($actor, $uuid);
        if ((int) $this->db->value('SELECT COUNT(*) FROM aesh_attendance WHERE session_id = ?', [$s['id']]) > 0) {
            throw new ValidationException(['session' => 'Une séance dont l\'appel est fait ne s\'annule pas.']);
        }
        $this->db->update('aesh_sessions', ['status' => 'ANNULEE'], ['id' => $s['id']]);
        $this->audit->log('aesh.session_cancelled', $actor->id, 'aesh_session', $uuid, null, null, (int) $s['antenne_id'], $request);
    }

    /** Feuille d'appel : apprenants admis + statut saisi. @return list<array<string,mixed>> */
    public function sheet(Actor $actor, array $session): array
    {
        AeshService::need($actor, 'aesh.view');
        return $this->db->all(
            "SELECT e.uuid, c.last_name, c.first_name, a.status AS attendance FROM aesh_enrollments e JOIN aesh_candidates c ON c.id = e.candidate_id
             LEFT JOIN aesh_attendance a ON a.enrollment_id = e.id AND a.session_id = ? WHERE e.cohort_id = ? AND e.status = 'ADMIS' ORDER BY c.last_name, c.first_name",
            [$session['id'], $session['cohort_id']]
        );
    }

    /** @param array<string,mixed> $statuses uuid d'apprenant => statut ; séance du jour ou passée seulement. */
    public function record(Actor $actor, string $uuid, array $statuses, Request $request): int
    {
        AeshService::need($actor, 'aesh.teach');
        $s = $this->session($actor, $uuid);
        if ($s['status'] !== 'PLANIFIEE') {
            throw new ValidationException(['session' => 'Séance annulée.']);
        }
        if ($s['session_date'] > gmdate('Y-m-d')) {
            throw new ValidationException(['session' => 'On ne fait pas l\'appel d\'une séance à venir.']);
        }
        $n = 0;
        $this->db->transaction(function () use ($actor, $s, $statuses, &$n): void {
            foreach ($statuses as $eu => $st) {
                if ($st === '' || $st === null) {
                    continue;
                }
                if (!isset(self::ATTENDANCE[(string) $st])) {
                    throw new ValidationException(['status' => 'Statut invalide.']);
                }
                $e = $this->db->one("SELECT id FROM aesh_enrollments WHERE uuid = ? AND cohort_id = ? AND status = 'ADMIS'", [(string) $eu, $s['cohort_id']]);
                if ($e === null) {
                    throw new ValidationException(['status' => 'Apprenant inconnu dans cette vague.']);
                }
                $this->db->execute('INSERT INTO aesh_attendance (session_id, enrollment_id, status, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)', [$s['id'], $e['id'], (string) $st, $actor->id, gmdate('Y-m-d H:i:s')]);
                $n++;
            }
        });
        $this->audit->log('aesh.attendance_recorded', $actor->id, 'aesh_session', $uuid, null, ['count' => $n], (int) $s['antenne_id'], $request);
        return $n;
    }

    /** Taux de présence d'un apprenant (séances dont l'appel est fait). @return array{present:int,total:int} */
    public function attendanceSummary(int $enrollmentId): array
    {
        $r = $this->db->one("SELECT SUM(status = 'PRESENT') AS p, COUNT(*) AS t FROM aesh_attendance WHERE enrollment_id = ?", [$enrollmentId]);
        return ['present' => (int) ($r['p'] ?? 0), 'total' => (int) ($r['t'] ?? 0)];
    }

    /** @param array<string,mixed> $cohort */
    private function open(array $cohort): void
    {
        if (in_array($cohort['status'], ['TERMINEE', 'ANNULEE'], true)) {
            throw new ValidationException(['cohort' => 'Vague close.']);
        }
    }

    private function trainerId(array $cohort, string $uuid): ?int
    {
        $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [$uuid]);
        if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $cohort['antenne_id']) || !$this->access->can((int) $u['id'], 'aesh.teach')) {
            return null;
        }
        return (int) $u['id'];
    }
}
