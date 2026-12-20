<?php
declare(strict_types=1);

namespace App\Services\Aesh;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\SequenceService;

/**
 * Évaluations, stages/soutenances, résultat final (proposé par l'un, validé par un AUTRE) et attestations.
 * Calcul entièrement en entiers : notes en centièmes de points, moyenne ramenée sur 20 (centièmes). Seuil de réussite : 10/20 partout.
 */
final class AeshAssessmentService
{
    public const KINDS = ['CONTROLE' => 'Contrôle', 'EXAMEN' => 'Examen', 'PRATIQUE' => 'Épreuve pratique'];
    public const INTERNSHIP_STATUSES = ['PLANIFIE' => 'Planifié', 'TERMINE' => 'Terminé', 'ANNULE' => 'Annulé'];
    public const PASS = 1000;

    public function __construct(private readonly Database $db, private readonly AuditLogger $audit, private readonly AeshService $aesh, private readonly SequenceService $seq)
    {
    }

    // ---------- évaluations et notes ----------

    /** @return list<array<string,mixed>> */
    public function assessments(array $cohort): array
    {
        return $this->db->all(
            'SELECT a.uuid, a.title, a.kind, a.assess_date, a.max_score, a.weight, c.title AS course, (SELECT COUNT(*) FROM aesh_grades g WHERE g.assessment_id = a.id) AS graded
             FROM aesh_assessments a LEFT JOIN aesh_courses c ON c.id = a.course_id WHERE a.cohort_id = ? ORDER BY a.assess_date DESC, a.id DESC',
            [$cohort['id']]
        );
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function addAssessment(Actor $actor, string $cohortUuid, array $in, Request $request): string
    {
        AeshService::need($actor, 'aesh.teach');
        $cohort = $this->aesh->cohort($actor, $cohortUuid);
        if (in_array($cohort['status'], ['TERMINEE', 'ANNULEE'], true)) {
            throw new ValidationException(['cohort' => 'Vague close.']);
        }
        $title = trim((string) ($in['title'] ?? ''));
        $kind = (string) ($in['kind'] ?? '');
        $date = (string) ($in['assess_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $max = filter_var($in['max_score'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $weight = filter_var($in['weight'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
        $e = [];
        if (mb_strlen($title) < 2 || mb_strlen($title) > 150) {
            $e['title'] = 'Intitulé de 2 à 150 caractères.';
        }
        if (!isset(self::KINDS[$kind])) {
            $e['kind'] = 'Type invalide.';
        }
        if ($d === false || $d->format('Y-m-d') !== $date) {
            $e['assess_date'] = 'Date invalide.';
        }
        if ($max === false) {
            $e['max_score'] = 'Barème : entier de 1 à 100.';
        }
        if ($weight === false) {
            $e['weight'] = 'Coefficient : entier de 1 à 10.';
        }
        $courseId = null;
        if (($in['course'] ?? '') !== '') {
            $c = $this->db->one('SELECT id FROM aesh_courses WHERE uuid = ? AND cohort_id = ?', [(string) $in['course'], $cohort['id']]);
            if ($c === null) {
                $e['course'] = 'Cours inconnu dans cette vague.';
            }
            $courseId = $c['id'] ?? null;
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->insert('aesh_assessments', ['uuid' => $uuid, 'cohort_id' => $cohort['id'], 'antenne_id' => $cohort['antenne_id'], 'course_id' => $courseId, 'title' => $title, 'kind' => $kind, 'assess_date' => $date, 'max_score' => $max, 'weight' => $weight, 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('aesh.assessment_added', $actor->id, 'aesh_assessment', $uuid, null, ['title' => $title], (int) $cohort['antenne_id'], $request);
        return $uuid;
    }

    /** @return array<string,mixed> */
    public function assessment(Actor $actor, string $uuid): array
    {
        AeshService::need($actor, 'aesh.view');
        $a = $this->db->one('SELECT a.*, c.uuid AS cohort_uuid, c.name AS cohort_name FROM aesh_assessments a JOIN aesh_cohorts c ON c.id = a.cohort_id WHERE a.uuid = ?', [$uuid]);
        if ($a === null || !$actor->scope->allows((int) $a['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $a;
    }

    /** @return list<array<string,mixed>> */
    public function gradeSheet(array $assessment): array
    {
        return $this->db->all(
            "SELECT e.uuid, e.result_validated_at, c.last_name, c.first_name, g.score FROM aesh_enrollments e JOIN aesh_candidates c ON c.id = e.candidate_id
             LEFT JOIN aesh_grades g ON g.enrollment_id = e.id AND g.assessment_id = ? WHERE e.cohort_id = ? AND e.status = 'ADMIS' ORDER BY c.last_name, c.first_name",
            [$assessment['id'], $assessment['cohort_id']]
        );
    }

    /** @param array<string,mixed> $scores uuid d'apprenant => note saisie (« 12,5 ») */
    public function saveGrades(Actor $actor, string $uuid, array $scores, Request $request): int
    {
        AeshService::need($actor, 'aesh.teach');
        $a = $this->assessment($actor, $uuid);
        $n = 0;
        $this->db->transaction(function () use ($actor, $a, $scores, &$n): void {
            foreach ($scores as $eu => $raw) {
                $raw = trim((string) $raw);
                if ($raw === '') {
                    continue;
                }
                $score = self::hundredths($raw);
                if ($score === null || $score > (int) $a['max_score'] * 100) {
                    throw new ValidationException(['score' => 'Note invalide : de 0 à ' . $a['max_score'] . ', deux décimales au plus.']);
                }
                $e = $this->db->one("SELECT id, result_validated_at FROM aesh_enrollments WHERE uuid = ? AND cohort_id = ? AND status = 'ADMIS'", [(string) $eu, $a['cohort_id']]);
                if ($e === null) {
                    throw new ValidationException(['score' => 'Apprenant inconnu dans cette vague.']);
                }
                if ($e['result_validated_at'] !== null) {
                    throw new ValidationException(['score' => 'Un résultat validé verrouille les notes.']);
                }
                $this->db->execute('INSERT INTO aesh_grades (assessment_id, enrollment_id, score, recorded_by, recorded_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE score = VALUES(score), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)', [$a['id'], $e['id'], $score, $actor->id, gmdate('Y-m-d H:i:s')]);
                $this->clearProposal((int) $e['id']);
                $n++;
            }
        });
        $this->audit->log('aesh.grades_saved', $actor->id, 'aesh_assessment', $uuid, null, ['count' => $n], (int) $a['antenne_id'], $request);
        return $n;
    }

    // ---------- stages, rapports, soutenances ----------

    /** @return list<array<string,mixed>> */
    public function internships(int $enrollmentId): array
    {
        return $this->db->all('SELECT uuid, structure_name, tutor_name, start_date, end_date, status, evaluation_score, report_submitted_on, defense_date, defense_score FROM aesh_internships WHERE enrollment_id = ? ORDER BY start_date', [$enrollmentId]);
    }

    /** @param array<string,mixed> $in */
    public function addInternship(Actor $actor, string $enrollmentUuid, array $in, Request $request): void
    {
        AeshService::need($actor, 'aesh.manage');
        $e = $this->aesh->enrollment($actor, $enrollmentUuid);
        $this->mustBeOpen($e);
        $structure = trim((string) ($in['structure_name'] ?? ''));
        $tutor = trim((string) ($in['tutor_name'] ?? ''));
        $start = (string) ($in['start_date'] ?? '');
        $end = (string) ($in['end_date'] ?? '');
        $ok = fn (string $v): bool => ($d = \DateTimeImmutable::createFromFormat('!Y-m-d', $v)) !== false && $d->format('Y-m-d') === $v;
        $err = [];
        if (mb_strlen($structure) < 2 || mb_strlen($structure) > 160 || mb_strlen($tutor) > 120) {
            $err['structure_name'] = 'Structure de 2 à 160 caractères ; tuteur 120 au plus.';
        }
        if (!$ok($start) || !$ok($end) || $end < $start) {
            $err['start_date'] = 'Dates invalides (fin après début).';
        }
        if ($err !== []) {
            throw new ValidationException($err);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('aesh_internships', ['uuid' => $uuid, 'enrollment_id' => $e['id'], 'antenne_id' => $e['antenne_id'], 'structure_name' => $structure, 'tutor_name' => $tutor === '' ? null : $tutor, 'start_date' => $start, 'end_date' => $end, 'status' => 'PLANIFIE', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->clearProposal((int) $e['id']);
        $this->audit->log('aesh.internship_added', $actor->id, 'aesh_internship', $uuid, null, null, (int) $e['antenne_id'], $request);
    }

    /** Suivi du stage : statut, note du tuteur, dépôt du rapport, soutenance et sa note (sur 20). @param array<string,mixed> $in */
    public function updateInternship(Actor $actor, string $uuid, array $in, Request $request): void
    {
        AeshService::need($actor, 'aesh.teach');
        $i = $this->db->one('SELECT i.*, e.result_validated_at FROM aesh_internships i JOIN aesh_enrollments e ON e.id = i.enrollment_id WHERE i.uuid = ?', [$uuid]);
        if ($i === null || !$actor->scope->allows((int) $i['antenne_id'])) {
            throw HttpException::notFound();
        }
        if ($i['result_validated_at'] !== null) {
            throw new ValidationException(['internship' => 'Un résultat validé verrouille le stage.']);
        }
        $status = (string) ($in['status'] ?? '');
        if (!isset(self::INTERNSHIP_STATUSES[$status])) {
            throw new ValidationException(['status' => 'Statut invalide.']);
        }
        $ev = $this->optScore((string) ($in['evaluation_score'] ?? ''), 'evaluation_score');
        $df = $this->optScore((string) ($in['defense_score'] ?? ''), 'defense_score');
        $report = $this->optDate((string) ($in['report_submitted_on'] ?? ''), 'report_submitted_on');
        $defDate = $this->optDate((string) ($in['defense_date'] ?? ''), 'defense_date');
        if (($ev !== null || $df !== null) && $status !== 'TERMINE') {
            throw new ValidationException(['status' => 'Les notes de stage et de soutenance se saisissent sur un stage terminé.']);
        }
        if ($df !== null && ($report === null || $defDate === null)) {
            throw new ValidationException(['defense_score' => 'La note de soutenance suppose le rapport déposé et la date de soutenance.']);
        }
        $this->db->update('aesh_internships', ['status' => $status, 'evaluation_score' => $ev, 'report_submitted_on' => $report, 'defense_date' => $defDate, 'defense_score' => $df, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $i['id']]);
        $this->clearProposal((int) $i['enrollment_id']);
        $this->audit->log('aesh.internship_updated', $actor->id, 'aesh_internship', $uuid, null, ['status' => $status], (int) $i['antenne_id'], $request);
    }

    // ---------- bilan, résultat, attestation ----------

    /** Bilan calculé d'un apprenant. @return array{rows:list<array<string,mixed>>,average:?int,missing:int,assessments:int,evaluation:?int,defense:?int,suggested:?string,blockers:list<string>} */
    public function summary(array $enrollment): array
    {
        $rows = $this->db->all(
            'SELECT a.title, a.max_score, a.weight, g.score FROM aesh_assessments a LEFT JOIN aesh_grades g ON g.assessment_id = a.id AND g.enrollment_id = ? WHERE a.cohort_id = ? ORDER BY a.assess_date, a.id',
            [$enrollment['id'], $enrollment['cohort_id']]
        );
        $sum = 0;
        $w = 0;
        $missing = 0;
        foreach ($rows as &$r) {
            if ($r['score'] === null) {
                $missing++;
                $r['on20'] = null;
                continue;
            }
            $r['on20'] = self::on20((int) $r['score'], (int) $r['max_score']);
            $sum += $r['on20'] * (int) $r['weight'];
            $w += (int) $r['weight'];
        }
        unset($r);
        $average = $rows === [] || $missing > 0 || $w === 0 ? null : intdiv(2 * $sum + $w, 2 * $w);
        $int = $this->db->one("SELECT evaluation_score, defense_score FROM aesh_internships WHERE enrollment_id = ? AND status = 'TERMINE' ORDER BY end_date DESC, id DESC LIMIT 1", [$enrollment['id']]);
        $ev = $int['evaluation_score'] ?? null;
        $df = $int['defense_score'] ?? null;
        $blockers = [];
        if ($rows === []) {
            $blockers[] = 'aucune évaluation dans la vague';
        } elseif ($missing > 0) {
            $blockers[] = "$missing évaluation(s) sans note";
        }
        if ($ev === null) {
            $blockers[] = 'note de stage manquante';
        }
        if ($df === null) {
            $blockers[] = 'note de soutenance manquante';
        }
        $suggested = $blockers === [] ? ($average >= self::PASS && (int) $ev >= self::PASS && (int) $df >= self::PASS ? 'REUSSI' : 'AJOURNE') : null;
        return ['rows' => $rows, 'average' => $average, 'missing' => $missing, 'assessments' => count($rows), 'evaluation' => $ev === null ? null : (int) $ev, 'defense' => $df === null ? null : (int) $df, 'suggested' => $suggested, 'blockers' => $blockers];
    }

    /** Calcule et enregistre le résultat à valider. Réservé à qui note ou gère ; refusé après validation. */
    public function propose(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('aesh.teach') && !$actor->can('aesh.manage')) {
            throw HttpException::forbidden();
        }
        $e = $this->aesh->enrollment($actor, $uuid);
        $this->mustBeOpen($e);
        $s = $this->summary($e);
        if ($s['suggested'] === null) {
            throw new ValidationException(['result' => 'Résultat incalculable : ' . implode(', ', $s['blockers']) . '.']);
        }
        $this->db->update('aesh_enrollments', ['result' => $s['suggested'], 'result_average' => $s['average'], 'result_proposed_by' => $actor->id, 'result_proposed_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $e['id']]);
        $this->audit->log('aesh.result_proposed', $actor->id, 'aesh_enrollment', $uuid, null, ['result' => $s['suggested']], (int) $e['antenne_id'], $request);
    }

    public function validate(Actor $actor, string $uuid, Request $request): void
    {
        AeshService::need($actor, 'aesh.validate');
        $e = $this->aesh->enrollment($actor, $uuid);
        if ($e['result'] === null || $e['result_validated_at'] !== null) {
            throw new ValidationException(['result' => 'Aucun résultat en attente de validation.']);
        }
        if ((int) $e['result_proposed_by'] === $actor->id) {
            throw new HttpException(403, 'On ne valide pas un résultat que l\'on a proposé.');
        }
        $s = $this->summary($e);
        if ($s['suggested'] !== $e['result']) {
            throw new ValidationException(['result' => 'Les notes ont changé depuis la proposition : proposez à nouveau.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('aesh_enrollments', ['result_validated_by' => $actor->id, 'result_validated_at' => $now, 'updated_at' => $now], ['id' => $e['id']]);
        $this->audit->log('aesh.result_validated', $actor->id, 'aesh_enrollment', $uuid, null, ['result' => $e['result']], (int) $e['antenne_id'], $request);
    }

    /** @return string uuid de l'attestation */
    public function issueCertificate(Actor $actor, string $uuid, Request $request): string
    {
        AeshService::need($actor, 'aesh.validate');
        return $this->db->transaction(function () use ($actor, $uuid, $request): string {
            $e = $this->aesh->enrollment($actor, $uuid);
            if ($e['result'] !== 'REUSSI' || $e['result_validated_at'] === null) {
                throw new ValidationException(['certificate' => 'Une attestation exige un résultat « réussi » validé.']);
            }
            if ($this->db->one('SELECT id FROM aesh_certificates WHERE enrollment_id = ?', [$e['id']]) !== null) {
                throw new ValidationException(['certificate' => 'Attestation déjà délivrée.']);
            }
            $year = (int) gmdate('Y');
            $no = sprintf('ATT-AESH-%d-%04d', $year, $this->seq->next('ATT-AESH', $year));
            $cu = Uuid::v4();
            $this->db->insert('aesh_certificates', ['uuid' => $cu, 'enrollment_id' => $e['id'], 'antenne_id' => $e['antenne_id'], 'number' => $no, 'issued_by' => $actor->id, 'issued_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('aesh.certificate_issued', $actor->id, 'aesh_certificate', $cu, null, ['number' => $no], (int) $e['antenne_id'], $request);
            return $cu;
        });
    }

    public function revokeCertificate(Actor $actor, string $certUuid, string $reason, Request $request): void
    {
        AeshService::need($actor, 'aesh.validate');
        $c = $this->certificate($actor, $certUuid);
        $reason = trim($reason);
        if ($c['revoked_at'] !== null) {
            throw new ValidationException(['certificate' => 'Déjà révoquée.']);
        }
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif : 5 à 255 caractères.']);
        }
        $this->db->update('aesh_certificates', ['revoked_by' => $actor->id, 'revoked_at' => gmdate('Y-m-d H:i:s'), 'revoke_reason' => $reason], ['id' => $c['id']]);
        $this->audit->log('aesh.certificate_revoked', $actor->id, 'aesh_certificate', $certUuid, null, ['reason' => $reason], (int) $c['antenne_id'], $request);
    }

    /** @return array<string,mixed> */
    public function certificate(Actor $actor, string $uuid): array
    {
        AeshService::need($actor, 'aesh.view');
        $c = $this->db->one(
            'SELECT f.*, e.result_average, e.uuid AS enrollment_uuid, c.last_name, c.first_name, c.birth_date, co.name AS cohort_name, co.start_date, co.end_date, a.name AS antenne_name
             FROM aesh_certificates f JOIN aesh_enrollments e ON e.id = f.enrollment_id JOIN aesh_candidates c ON c.id = e.candidate_id JOIN aesh_cohorts co ON co.id = e.cohort_id JOIN antennes a ON a.id = f.antenne_id WHERE f.uuid = ?',
            [$uuid]
        );
        if ($c === null || !$actor->scope->allows((int) $c['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $c;
    }

    // ---------- utilitaires ----------

    /** « 12,5 » -> 1250 ; null si invalide. */
    public static function hundredths(string $raw): ?int
    {
        $raw = str_replace(',', '.', trim($raw));
        if (!preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?$/', $raw, $m)) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** Note (centièmes de points) ramenée sur 20, en centièmes, arrondie. */
    public static function on20(int $scoreHundredths, int $max): int
    {
        return intdiv($scoreHundredths * 40 + $max, 2 * $max);
    }

    private function optScore(string $raw, string $key): ?int
    {
        if (trim($raw) === '') {
            return null;
        }
        $v = self::hundredths($raw);
        if ($v === null || $v > 2000) {
            throw new ValidationException([$key => 'Note sur 20, deux décimales au plus.']);
        }
        return $v;
    }

    private function optDate(string $raw, string $key): ?string
    {
        if (trim($raw) === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if ($d === false || $d->format('Y-m-d') !== $raw) {
            throw new ValidationException([$key => 'Date invalide.']);
        }
        return $raw;
    }

    /** @param array<string,mixed> $e */
    private function mustBeOpen(array $e): void
    {
        if ($e['status'] !== 'ADMIS' || $e['result_validated_at'] !== null) {
            throw new ValidationException(['status' => 'Apprenant non modifiable (non admis ou résultat validé).']);
        }
    }

    /** Toute modification de notes ou de stage invalide une proposition non validée. */
    private function clearProposal(int $enrollmentId): void
    {
        $this->db->execute('UPDATE aesh_enrollments SET result = NULL, result_average = NULL, result_proposed_by = NULL, result_proposed_at = NULL WHERE id = ? AND result_validated_at IS NULL', [$enrollmentId]);
    }
}
