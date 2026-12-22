<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Notes de période et bulletins. Notes en centièmes (entiers, jamais de flottant). Commentaires chiffrés.
 * Un bulletin validé verrouille les notes de l'enfant pour la période. La publication aux parents est un acte distinct,
 * motivé et journalisé ; il n'existe aucun accès parent avant la Phase 5.
 */
final class SchoolService
{
    public const PURPOSE = 'school';
    public const PERIODS = ['T1' => '1er trimestre', 'T2' => '2e trimestre', 'T3' => '3e trimestre'];
    public const DEFAULT_MAX_X100 = 2000;

    public function __construct(private readonly Database $db, private readonly Crypto $crypto, private readonly AuditLogger $audit)
    {
    }

    /** « 14 », « 14,5 », « 14.25 » -> centièmes. Retourne null si invalide. Aucun flottant. */
    public static function parseScore(string $s): ?int
    {
        $s = trim($s);
        if (!preg_match('/^(\d{1,2})(?:[.,](\d{1,2}))?$/', $s, $m)) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /**
     * Moyenne sur 20 en centièmes, sans coefficient (les matières sans note sont ignorées). Entiers uniquement, arrondi au plus proche.
     * @param list<array<string,mixed>> $grades lignes avec score_x100 et max_x100
     */
    public static function average(array $grades): ?int
    {
        $sum = 0;
        $n = 0;
        foreach ($grades as $g) {
            if ($g['score_x100'] !== null) {
                $sum += intdiv((int) $g['score_x100'] * self::DEFAULT_MAX_X100 * 2 + (int) $g['max_x100'], 2 * (int) $g['max_x100']);
                $n++;
            }
        }
        return $n === 0 ? null : intdiv(2 * $sum + $n, 2 * $n);
    }

    public static function formatScore(?int $x100): string
    {
        if ($x100 === null) {
            return '';
        }
        $cents = $x100 % 100;
        return intdiv($x100, 100) . ($cents === 0 ? '' : ',' . rtrim(str_pad((string) $cents, 2, '0', STR_PAD_LEFT), '0'));
    }

    /** @return list<array<string,mixed>> classes visibles (lecture) */
    public function groups(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('g.antenne_id');
        $sql = "SELECT g.uuid, g.name, g.kind, y.label AS year_label, a.name AS antenne_name FROM classes_groups g
                JOIN school_years y ON y.id = g.school_year_id JOIN antennes a ON a.id = g.antenne_id WHERE g.is_active = 1 AND $cond";
        if (!$actor->can('school.read_all') && !$actor->can('school.grade_all')) {
            $sql .= ' AND EXISTS (SELECT 1 FROM class_group_staff s WHERE s.class_group_id = g.id AND s.user_id = ?)';
            $p[] = $actor->id;
        }
        return $this->db->all($sql . ' ORDER BY y.start_date DESC, a.name, g.name LIMIT 300', $p);
    }

    /** @return array<string,mixed> */
    public function group(Actor $actor, string $uuid): array
    {
        $g = $this->db->one('SELECT g.*, y.label AS year_label FROM classes_groups g JOIN school_years y ON y.id = g.school_year_id WHERE g.uuid = ? AND g.is_active = 1', [$uuid]);
        if ($g === null || !$actor->scope->allows((int) $g['antenne_id'])) {
            throw HttpException::notFound();
        }
        $all = $actor->can('school.read_all') || $actor->can('school.grade_all');
        if (!$all && (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$g['id'], $actor->id]) === 0) {
            throw HttpException::notFound();
        }
        return $g;
    }

    private function canGrade(Actor $actor, array $g): bool
    {
        if ($actor->can('school.grade_all')) {
            return true;
        }
        return $actor->can('school.grade')
            && (int) $this->db->value('SELECT COUNT(*) FROM class_group_staff WHERE class_group_id = ? AND user_id = ?', [$g['id'], $actor->id]) > 0;
    }

    /** @return list<array<string,mixed>> enfants inscrits (actifs) de la classe */
    private function pupils(array $g): array
    {
        return $this->db->all(
            "SELECT c.id, c.uuid, c.matricule, c.last_name, c.first_name FROM enrollments e JOIN children c ON c.id = e.child_id
             WHERE e.class_group_id = ? AND e.status = 'ACTIVE' AND c.status = 'INSCRIT' ORDER BY c.last_name, c.first_name LIMIT 300",
            [$g['id']]
        );
    }

    /** @return list<string> matières connues (emploi du temps + notes déjà saisies) */
    public function subjects(array $g): array
    {
        $rows = $this->db->all(
            'SELECT subject FROM timetable_slots WHERE class_group_id = ? UNION SELECT subject FROM school_grades WHERE class_group_id = ? ORDER BY subject',
            [$g['id'], $g['id']]
        );
        return array_column($rows, 'subject');
    }

    /** @return array{group:array<string,mixed>,rows:list<array<string,mixed>>,canGrade:bool} */
    public function sheet(Actor $actor, string $groupUuid, string $period, string $subject): array
    {
        $g = $this->group($actor, $groupUuid);
        $this->assertPeriod($period);
        $rows = [];
        foreach ($this->pupils($g) as $p) {
            $gr = $this->db->one('SELECT * FROM school_grades WHERE child_id = ? AND class_group_id = ? AND subject = ? AND period = ?', [$p['id'], $g['id'], $subject, $period]);
            $rows[] = [
                'uuid' => $p['uuid'], 'matricule' => $p['matricule'], 'name' => $p['last_name'] . ' ' . $p['first_name'],
                'score' => $gr === null ? '' : self::formatScore($gr['score_x100'] === null ? null : (int) $gr['score_x100']),
                'comment' => $gr === null || $gr['comment_enc'] === null ? '' : $this->crypto->decrypt($gr['comment_enc'], self::PURPOSE),
                'locked' => $this->isLocked((int) $p['id'], (int) $g['school_year_id'], $period),
            ];
        }
        return ['group' => $g, 'rows' => $rows, 'canGrade' => $this->canGrade($actor, $g)];
    }

    private function isLocked(int $childId, int $yearId, string $period): bool
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM report_cards WHERE child_id = ? AND school_year_id = ? AND period = ? AND status = 'VALIDE'", [$childId, $yearId, $period]) > 0;
    }

    private function assertPeriod(string $period): void
    {
        if (!isset(self::PERIODS[$period])) {
            throw new ValidationException(['period' => 'Période invalide.']);
        }
    }

    /**
     * @param array<string,string> $scores childUuid => note @param array<string,string> $comments childUuid => commentaire
     * @return int nombre de lignes enregistrées
     */
    public function saveGrades(Actor $actor, string $groupUuid, string $period, string $subject, array $scores, array $comments, Request $request): int
    {
        $g = $this->group($actor, $groupUuid);
        if (!$this->canGrade($actor, $g)) {
            throw HttpException::forbidden();
        }
        $this->assertPeriod($period);
        $subject = trim($subject);
        if ($subject === '' || mb_strlen($subject) > 80) {
            throw new ValidationException(['subject' => 'Matière obligatoire (80 caractères maximum).']);
        }
        $pupils = [];
        foreach ($this->pupils($g) as $p) {
            $pupils[$p['uuid']] = $p;
        }
        $errors = [];
        $todo = [];
        foreach ($pupils as $uuid => $p) {
            $raw = trim((string) ($scores[$uuid] ?? ''));
            $com = trim((string) ($comments[$uuid] ?? ''));
            if ($raw === '' && $com === '') {
                continue;
            }
            $score = null;
            if ($raw !== '') {
                $score = self::parseScore($raw);
                if ($score === null || $score > self::DEFAULT_MAX_X100) {
                    $errors['score'] = 'Note invalide pour ' . $p['last_name'] . ' : nombre de 0 à 20 (deux décimales au plus).';
                    break;
                }
            }
            if (mb_strlen($com) > 1000) {
                $errors['comment'] = 'Appréciation trop longue (1000 caractères) pour ' . $p['last_name'] . '.';
                break;
            }
            $todo[] = [$p, $score, $com];
        }
        if ($errors === [] && $todo === []) {
            $errors['score'] = 'Aucune note ni appréciation à enregistrer.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return (int) $this->db->transaction(function () use ($actor, $g, $period, $subject, $todo, $request): int {
            $n = 0;
            $now = gmdate('Y-m-d H:i:s');
            foreach ($todo as [$p, $score, $com]) {
                if ($this->isLocked((int) $p['id'], (int) $g['school_year_id'], $period)) {
                    throw new ValidationException(['period' => 'Le bulletin de ' . $p['last_name'] . ' est validé : les notes sont verrouillées.']);
                }
                $existing = $this->db->one('SELECT id FROM school_grades WHERE child_id = ? AND class_group_id = ? AND subject = ? AND period = ? FOR UPDATE', [$p['id'], $g['id'], $subject, $period]);
                $data = ['score_x100' => $score, 'comment_enc' => $com === '' ? null : $this->crypto->encrypt($com, self::PURPOSE), 'graded_by' => $actor->id, 'graded_at' => $now];
                if ($existing === null) {
                    $this->db->insert('school_grades', $data + ['uuid' => Uuid::v4(), 'class_group_id' => $g['id'], 'child_id' => $p['id'], 'subject' => $subject, 'period' => $period, 'max_x100' => self::DEFAULT_MAX_X100]);
                } else {
                    $this->db->update('school_grades', $data, ['id' => $existing['id']]);
                }
                $n++;
            }
            // Audit : métadonnées uniquement (jamais les notes ni les commentaires).
            $this->audit->log('school.grades_saved', $actor->id, 'class_group', $g['uuid'], null, ['period' => $period, 'subject' => $subject, 'count' => $n], (int) $g['antenne_id'], $request);
            return $n;
        });
    }

    // ---------- bulletins ----------

    /** @return list<array<string,mixed>> */
    public function reportList(Actor $actor, string $groupUuid, string $period): array
    {
        $g = $this->group($actor, $groupUuid);
        $this->assertPeriod($period);
        $out = [];
        foreach ($this->pupils($g) as $p) {
            $rc = $this->db->one('SELECT status, published_at FROM report_cards WHERE child_id = ? AND school_year_id = ? AND period = ?', [$p['id'], $g['school_year_id'], $period]);
            $out[] = ['uuid' => $p['uuid'], 'matricule' => $p['matricule'], 'name' => $p['last_name'] . ' ' . $p['first_name'], 'status' => $rc['status'] ?? null, 'published' => !empty($rc['published_at'])];
        }
        return $out;
    }

    /** @return array<string,mixed> */
    public function report(Actor $actor, string $groupUuid, string $childUuid, string $period): array
    {
        $g = $this->group($actor, $groupUuid);
        $this->assertPeriod($period);
        $p = $this->pupil($g, $childUuid);
        $rc = $this->db->one('SELECT * FROM report_cards WHERE child_id = ? AND school_year_id = ? AND period = ?', [$p['id'], $g['school_year_id'], $period]);
        $grades = $this->db->all('SELECT subject, score_x100, max_x100, comment_enc FROM school_grades WHERE child_id = ? AND class_group_id = ? AND period = ? ORDER BY subject', [$p['id'], $g['id'], $period]);
        foreach ($grades as &$gr) {
            $gr['score'] = self::formatScore($gr['score_x100'] === null ? null : (int) $gr['score_x100']);
            $gr['comment'] = $gr['comment_enc'] === null ? '' : $this->crypto->decrypt($gr['comment_enc'], self::PURPOSE);
            unset($gr['comment_enc']);
        }
        return [
            'group' => $g, 'child' => $p, 'period' => $period, 'grades' => $grades, 'average' => self::formatScore(self::average($grades)), 'canGrade' => $this->canGrade($actor, $g),
            'status' => $rc['status'] ?? null, 'published_at' => $rc['published_at'] ?? null,
            'appreciation' => $rc === null || $rc['appreciation_enc'] === null ? '' : $this->crypto->decrypt($rc['appreciation_enc'], self::PURPOSE),
        ];
    }

    /** @return array<string,mixed> */
    private function pupil(array $g, string $childUuid): array
    {
        foreach ($this->pupils($g) as $p) {
            if ($p['uuid'] === $childUuid) {
                return $p;
            }
        }
        throw HttpException::notFound();
    }

    public function saveAppreciation(Actor $actor, string $groupUuid, string $childUuid, string $period, string $text, Request $request): void
    {
        $g = $this->group($actor, $groupUuid);
        if (!$this->canGrade($actor, $g)) {
            throw HttpException::forbidden();
        }
        $this->assertPeriod($period);
        $p = $this->pupil($g, $childUuid);
        $text = trim($text);
        if (mb_strlen($text) > 3000) {
            throw new ValidationException(['appreciation' => 'Appréciation trop longue (3000 caractères).']);
        }
        $this->db->transaction(function () use ($actor, $g, $p, $period, $text, $request): void {
            $rc = $this->lockCard($g, $p, $period);
            if ($rc['status'] !== 'BROUILLON') {
                throw new ValidationException(['period' => 'Bulletin validé : l\'appréciation est verrouillée.']);
            }
            $this->db->update('report_cards', ['appreciation_enc' => $text === '' ? null : $this->crypto->encrypt($text, self::PURPOSE), 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $rc['id']]);
            $this->audit->log('school.report_saved', $actor->id, 'report_card', $rc['uuid'], null, ['period' => $period], (int) $g['antenne_id'], $request);
        });
    }

    /** @return array<string,mixed> bulletin verrouillé (créé en brouillon au besoin) */
    private function lockCard(array $g, array $p, string $period): array
    {
        $rc = $this->db->one('SELECT * FROM report_cards WHERE child_id = ? AND school_year_id = ? AND period = ? FOR UPDATE', [$p['id'], $g['school_year_id'], $period]);
        if ($rc !== null) {
            return $rc;
        }
        $now = gmdate('Y-m-d H:i:s');
        $uuid = Uuid::v4();
        $this->db->insert('report_cards', ['uuid' => $uuid, 'child_id' => $p['id'], 'school_year_id' => $g['school_year_id'], 'class_group_id' => $g['id'], 'period' => $period, 'status' => 'BROUILLON', 'created_at' => $now, 'updated_at' => $now]);
        return $this->db->one('SELECT * FROM report_cards WHERE uuid = ? FOR UPDATE', [$uuid]);
    }

    public function validate(Actor $actor, string $groupUuid, string $childUuid, string $period, Request $request): void
    {
        $g = $this->group($actor, $groupUuid);
        if (!$actor->can('school.report.validate')) {
            throw HttpException::forbidden();
        }
        $this->assertPeriod($period);
        $p = $this->pupil($g, $childUuid);
        $this->db->transaction(function () use ($actor, $g, $p, $period, $request): void {
            $rc = $this->lockCard($g, $p, $period);
            if ($rc['status'] !== 'BROUILLON') {
                throw new ValidationException(['period' => 'Bulletin déjà validé.']);
            }
            if ((int) $this->db->value('SELECT COUNT(*) FROM school_grades WHERE child_id = ? AND class_group_id = ? AND period = ?', [$p['id'], $g['id'], $period]) === 0) {
                throw new ValidationException(['period' => 'Aucune note ni appréciation de matière pour cette période.']);
            }
            $this->db->update('report_cards', ['status' => 'VALIDE', 'validated_by' => $actor->id, 'validated_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $rc['id']]);
            $this->audit->log('school.report_validated', $actor->id, 'report_card', $rc['uuid'], null, ['period' => $period, 'child' => $p['uuid']], (int) $g['antenne_id'], $request);
        });
    }

    /** Publication (ou retrait) vers les parents : acte explicite, motivé, journalisé. */
    public function setPublished(Actor $actor, string $groupUuid, string $childUuid, string $period, bool $publish, string $reason, Request $request): void
    {
        $g = $this->group($actor, $groupUuid);
        if (!$actor->can('school.report.publish')) {
            throw HttpException::forbidden();
        }
        $this->assertPeriod($period);
        $p = $this->pupil($g, $childUuid);
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif obligatoire (5 à 255 caractères).']);
        }
        $this->db->transaction(function () use ($actor, $g, $p, $period, $publish, $reason, $request): void {
            $rc = $this->lockCard($g, $p, $period);
            if ($rc['status'] !== 'VALIDE') {
                throw new ValidationException(['period' => 'Seul un bulletin validé peut être publié.']);
            }
            if ($publish === ($rc['published_at'] !== null)) {
                throw new ValidationException(['period' => $publish ? 'Déjà publié.' : 'Non publié.']);
            }
            $this->db->update('report_cards', [
                'published_by' => $publish ? $actor->id : null, 'published_at' => $publish ? gmdate('Y-m-d H:i:s') : null, 'updated_at' => gmdate('Y-m-d H:i:s'),
            ], ['id' => $rc['id']]);
            $this->audit->log($publish ? 'school.report_published' : 'school.report_unpublished', $actor->id, 'report_card', $rc['uuid'], null, ['period' => $period, 'child' => $p['uuid'], 'reason' => $reason], (int) $g['antenne_id'], $request);
        });
    }
}
