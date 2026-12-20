<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Time;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/**
 * Dossier de suivi : contenus chiffrés (usage « clinical »), brouillon -> validation (immuable) -> addenda,
 * visibilité PRIVATE / TEAM / PARENT (le partage au portail parent est un acte explicite, tracé).
 */
final class ClinicalService
{
    public const PURPOSE = 'clinical';
    public const ABC_FIELDS = ['antecedent' => 'Antécédent', 'behavior' => 'Comportement', 'consequence' => 'Conséquence'];
    /** Point de séance (cahier des charges §4.4) : le champ « text » porte les observations. */
    public const SEANCE_FIELDS = [
        'objectives' => 'Objectifs de la séance', 'activities' => 'Activités réalisées', 'participation' => "Participation de l'enfant",
        'progress' => 'Progrès constatés', 'difficulties' => 'Difficultés rencontrées', 'recommendations' => 'Recommandations', 'next_objectives' => 'Objectifs de la prochaine séance',
    ];
    public const VISIBILITIES = ['PRIVATE' => 'Note privée (auteur seul)', 'TEAM' => 'Équipe de suivi', 'PARENT' => 'Partagé aux parents'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly ClinicalAccess $access,
        private readonly AuditLogger $audit,
        private readonly AssessmentTemplateService $templates,
    ) {
    }

    /** @param array<string,mixed> $c */
    private function seal(array $c): string
    {
        return $this->crypto->encrypt(json_encode($c, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), self::PURPOSE);
    }

    /** @return array<string,mixed> */
    private function open(string $enc): array
    {
        try {
            return json_decode($this->crypto->decrypt($enc, self::PURPOSE), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            return ['title' => '(contenu illisible)', 'text' => ''];
        }
    }

    /** @param array<string,mixed> $in @return array<string,mixed> contenu validé */
    private function validateContent(string $kind, array $in, ?array $template = null): array
    {
        $e = [];
        $title = trim((string) ($in['title'] ?? ''));
        $text = trim((string) ($in['text'] ?? ''));
        if ($title === '' || mb_strlen($title) > 150) {
            $e['title'] = 'Titre obligatoire (150 caractères maximum).';
        }
        $content = ['title' => $title];
        if ($kind === 'ABC') {
            foreach (self::ABC_FIELDS as $k => $label) {
                $v = trim((string) ($in[$k] ?? ''));
                if ($v === '' || mb_strlen($v) > 2000) {
                    $e[$k] = "« $label » est obligatoire (2000 caractères maximum).";
                }
                $content[$k] = $v;
            }
            $content['intensity'] = max(1, min(5, (int) ($in['intensity'] ?? 1)));
            $content['duration_seconds'] = max(0, min(86400, (int) ($in['duration_seconds'] ?? 0)));
            $content['context'] = mb_substr(trim((string) ($in['context'] ?? '')), 0, 255);
            if ($text !== '' && mb_strlen($text) > 20000) {
                $e['text'] = 'Texte trop long.';
            }
            $content['text'] = $text;
        } else {
            $withGrid = $kind === 'EVALUATION' && $template !== null;
            if (($text === '' && !$withGrid) || mb_strlen($text) > 20000) {
                $e['text'] = 'Contenu obligatoire (20 000 caractères maximum).';
            }
            $content['text'] = $text;
            if ($kind === 'SEANCE') {
                foreach (self::SEANCE_FIELDS as $k => $label) {
                    $v = trim((string) ($in[$k] ?? ''));
                    if (mb_strlen($v) > 3000) {
                        $e[$k] = "« $label » : 3000 caractères maximum.";
                    }
                    $content[$k] = $v;
                }
            }
            if ($kind === 'EVALUATION') {
                $content['instrument'] = mb_substr(trim((string) ($in['instrument'] ?? '')), 0, 150);
                if ($withGrid) {
                    // Instantané de la grille : le contenu reste lisible même si le modèle est versionné ensuite.
                    $content['template'] = ['uuid' => $template['uuid'], 'name' => $template['name'], 'version' => (int) $template['version'], 'items' => $template['items']];
                    $content['instrument'] = $template['name'] . ' v' . $template['version'];
                    try {
                        $content['answers'] = AssessmentTemplateService::validateAnswers($template['items'], is_array($in['answers'] ?? null) ? $in['answers'] : []);
                    } catch (ValidationException $ex) {
                        $e += $ex->errors;
                    }
                }
            }
            if ($kind === 'BILAN') {
                foreach (['period_start', 'period_end'] as $k) {
                    $d = trim((string) ($in[$k] ?? ''));
                    $o = $d === '' ? null : \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
                    if ($d !== '' && ($o === false || $o->format('Y-m-d') !== $d)) {
                        $e[$k] = 'Date de période invalide.';
                    }
                    $content[$k] = $d;
                }
                if (empty($e['period_start']) && empty($e['period_end']) && $content['period_start'] !== '' && $content['period_end'] !== '' && $content['period_end'] < $content['period_start']) {
                    $e['period_end'] = 'La fin de période précède son début.';
                }
            }
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        return $content;
    }

    /** @return list<array<string,mixed>> métadonnées + titre déchiffré, selon les droits */
    public function list(Actor $actor, array $ctx, ?Request $request = null): array
    {
        $child = $ctx['child'];
        $kinds = $this->access->readableKinds($actor, $ctx['mode']);
        if ($kinds === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($kinds), '?'));
        $rows = $this->db->all(
            "SELECT r.*, u.display_name AS author FROM clinical_records r JOIN users u ON u.id = r.author_id
             WHERE r.child_id = ? AND r.deleted_at IS NULL AND r.kind IN ($in) AND (r.visibility <> 'PRIVATE' OR r.author_id = ?) AND (r.status = 'VALIDE' OR r.author_id = ? OR (r.status = 'SOUMIS' AND ? = 1))
             ORDER BY r.occurred_at DESC, r.id DESC LIMIT 200",
            array_merge([$child['id']], $kinds, [$actor->id, $actor->id, $actor->can('clinical.review') ? 1 : 0])
        );
        foreach ($rows as &$r) {
            $r['title'] = $this->open($r['content_enc'])['title'] ?? '';
            unset($r['content_enc']);
        }
        $this->access->logAccess($actor, (int) $child['id'], 'clinical.list.' . $ctx['mode'], null, $request?->ip());
        return $rows;
    }

    /** @return array<string,mixed> enregistrement + contenu déchiffré + addenda ; 404 si non lisible */
    public function show(Actor $actor, array $ctx, string $recordUuid, ?string $purpose, ?Request $request = null): array
    {
        $rec = $this->find($ctx['child'], $recordUuid);
        if (!$this->access->canReadRecord($actor, $ctx['mode'], $rec)) {
            throw HttpException::notFound();
        }
        if ($rec['kind'] === 'MEDICAL' && ($purpose === null || mb_strlen(trim($purpose)) < 5)) {
            throw new ValidationException(['purpose' => 'Un motif d\'accès (5 caractères minimum) est obligatoire pour une donnée médicale.']);
        }
        $rec['content'] = $this->open($rec['content_enc']);
        unset($rec['content_enc']);
        $rec['author'] = $this->db->value('SELECT display_name FROM users WHERE id = ?', [$rec['author_id']]);
        $rec['addenda'] = array_map(function (array $a): array {
            return ['uuid' => $a['uuid'], 'created_at' => $a['created_at'], 'author' => $a['author'], 'content' => $this->open($a['content_enc'])];
        }, $this->db->all(
            'SELECT a.*, u.display_name AS author FROM clinical_record_addenda a JOIN users u ON u.id = a.author_id WHERE a.record_id = ? ORDER BY a.id',
            [$rec['id']]
        ));
        $rec['reviews'] = $this->db->all('SELECT l.action, l.reason, l.created_at, u.display_name AS who FROM clinical_review_log l JOIN users u ON u.id = l.user_id WHERE l.record_id = ? ORDER BY l.id', [$rec['id']]);
        $rec['replies'] = [];
        $rec['reads'] = [];
        if ($rec['visibility'] === 'PARENT') { // échanges avec la famille : conservés dans l'historique du dossier
            foreach ($this->db->all('SELECT r.uuid, r.kind, r.body_enc, r.created_at, g.first_name, g.last_name FROM record_replies r JOIN guardians g ON g.id = r.guardian_id WHERE r.record_id = ? ORDER BY r.id', [$rec['id']]) as $q) {
                try {
                    $q['body'] = $this->crypto->decrypt((string) $q['body_enc'], 'message');
                } catch (\Throwable) {
                    $q['body'] = '(illisible)';
                }
                unset($q['body_enc']);
                $rec['replies'][] = $q;
            }
            $rec['reads'] = $this->db->all('SELECT d.read_at, g.first_name, g.last_name FROM record_reads d JOIN guardians g ON g.id = d.guardian_id WHERE d.record_id = ? ORDER BY d.read_at', [$rec['id']]);
            if ((int) $rec['author_id'] === $actor->id) {
                $this->db->execute('UPDATE record_replies SET seen_at = ? WHERE record_id = ? AND seen_at IS NULL', [gmdate('Y-m-d H:i:s'), $rec['id']]);
            }
        }
        $this->access->logAccess($actor, (int) $ctx['child']['id'], 'clinical.record.' . strtolower($rec['kind']), $purpose ?? $rec['uuid'], $request?->ip());
        return $rec;
    }

    /** @return array<string,mixed> @throws HttpException */
    private function find(array $child, string $uuid, bool $lock = false): array
    {
        return $this->db->one('SELECT * FROM clinical_records WHERE uuid = ? AND child_id = ? AND deleted_at IS NULL' . ($lock ? ' FOR UPDATE' : ''), [$uuid, $child['id']]) ?? throw HttpException::notFound();
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $child, string $kind, array $in, Request $request): string
    {
        if (!isset(ClinicalAccess::KIND_LABELS[$kind]) || !$this->access->canWriteKind($actor, $kind)) {
            throw HttpException::forbidden();
        }
        $vis = (string) ($in['visibility'] ?? 'TEAM');
        if (!in_array($vis, $kind === 'MEDICAL' ? ['TEAM'] : ['TEAM', 'PRIVATE'], true)) {
            throw new ValidationException(['visibility' => 'Visibilité invalide (le partage aux parents se fait après validation).']);
        }
        $occurred = trim((string) ($in['occurred_at'] ?? '')) === '' ? gmdate('Y-m-d H:i:s') : Time::localToUtc((string) $in['occurred_at']);
        if ($occurred === null || $occurred > gmdate('Y-m-d H:i:s', time() + 3600)) {
            throw new ValidationException(['occurred_at' => 'Date et heure invalides (pas dans le futur).']);
        }
        $template = null;
        if ($kind === 'EVALUATION' && trim((string) ($in['template'] ?? '')) !== '') {
            $template = $this->templates->findActive((string) $in['template']);
        }
        $content = $this->validateContent($kind, $in, $template);
        $sessionId = null;
        if ($kind === 'SEANCE') {
            $s = $this->db->one(
                'SELECT s.id FROM therapy_sessions s JOIN session_participants p ON p.session_id = s.id WHERE s.uuid = ? AND p.child_id = ? AND s.therapist_id = ?',
                [(string) ($in['session'] ?? ''), $child['id'], $actor->id]
            );
            if ($s === null) {
                throw new ValidationException(['session' => 'Séance invalide : seul le thérapeute de la séance rédige son compte rendu.']);
            }
            $sessionId = (int) $s['id'];
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $validateNow = !empty($in['validate_now']);
        if ($validateNow && $kind === 'SEANCE') {
            throw new ValidationException(['record' => 'Un compte rendu de séance est soumis à relecture : enregistrez-le puis soumettez-le.']);
        }
        $this->db->transaction(function () use ($actor, $child, $kind, $vis, $occurred, $content, $sessionId, $uuid, $now, $validateNow, $request, $template): void {
            $this->db->insert('clinical_records', [
                'uuid' => $uuid, 'child_id' => $child['id'], 'kind' => $kind, 'occurred_at' => $occurred, 'author_id' => $actor->id,
                'visibility' => $vis, 'status' => $validateNow ? 'VALIDE' : 'BROUILLON', 'content_enc' => $this->seal($content),
                'session_id' => $sessionId, 'template_id' => $template['id'] ?? null, 'validated_at' => $validateNow ? $now : null, 'created_at' => $now, 'updated_at' => $now,
            ]);
            // Journal d'audit : identifiants et métadonnées seulement, jamais le contenu.
            $this->audit->log('clinical.created', $actor->id, 'clinical_record', $uuid, null, ['kind' => $kind, 'visibility' => $vis, 'child' => $child['uuid']], (int) $child['current_antenne_id'], $request);
        });
        return $uuid;
    }

    /** @param array<string,mixed> $in */
    public function update(Actor $actor, array $child, string $recordUuid, array $in, Request $request): void
    {
        $rec = $this->find($child, $recordUuid);
        $this->assertOwnDraft($actor, $rec);
        $vis = (string) ($in['visibility'] ?? $rec['visibility']);
        if (!in_array($vis, $rec['kind'] === 'MEDICAL' ? ['TEAM'] : ['TEAM', 'PRIVATE'], true)) {
            throw new ValidationException(['visibility' => 'Visibilité invalide.']);
        }
        $snapshot = null;
        if ($rec['template_id'] !== null) { // la grille d'un brouillon ne change pas : on réutilise son instantané
            $old = $this->open($rec['content_enc']);
            $snapshot = ['uuid' => $old['template']['uuid'], 'name' => $old['template']['name'], 'version' => $old['template']['version'], 'items' => $old['template']['items']];
        }
        $content = $this->validateContent($rec['kind'], $in, $snapshot);
        $this->db->update('clinical_records', ['content_enc' => $this->seal($content), 'visibility' => $vis, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $rec['id']]);
        $this->audit->log('clinical.updated', $actor->id, 'clinical_record', $rec['uuid'], null, ['kind' => $rec['kind']], (int) $child['current_antenne_id'], $request);
    }

    /** @param array<string,mixed> $rec */
    private function assertOwnDraft(Actor $actor, array $rec): void
    {
        if ((int) $rec['author_id'] !== $actor->id || !$this->access->canWriteKind($actor, $rec['kind'])) {
            throw HttpException::forbidden();
        }
        if ($rec['status'] !== 'BROUILLON') {
            throw new ValidationException(['record' => 'Un écrit validé n\'est plus modifiable : ajoutez un addendum.']);
        }
    }

    public function validate(Actor $actor, array $child, string $recordUuid, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $child, $recordUuid, $request): void {
            $rec = $this->find($child, $recordUuid, true);
            $this->assertOwnDraft($actor, $rec);
            if ($rec['kind'] === 'SEANCE') {
                throw new ValidationException(['record' => 'Un compte rendu de séance se soumet à un relecteur ; on ne valide pas son propre compte rendu.']);
            }
            $this->db->update('clinical_records', ['status' => 'VALIDE', 'validated_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $rec['id']]);
            $this->audit->log('clinical.validated', $actor->id, 'clinical_record', $rec['uuid'], null, ['kind' => $rec['kind']], (int) $child['current_antenne_id'], $request);
        });
    }

    /** Brouillon → SOUMIS (relecture). Réservé à l'auteur. */
    public function submit(Actor $actor, array $child, string $recordUuid, Request $request): array
    {
        return $this->db->transaction(function () use ($actor, $child, $recordUuid, $request): array {
            $rec = $this->find($child, $recordUuid, true);
            $this->assertOwnDraft($actor, $rec);
            if ($rec['kind'] === 'MEDICAL' || $rec['visibility'] === 'PRIVATE') {
                throw new ValidationException(['record' => 'Seul un écrit d\'équipe peut être soumis à relecture (ni note privée, ni donnée médicale).']);
            }
            $now = gmdate('Y-m-d H:i:s');
            $this->db->update('clinical_records', ['status' => 'SOUMIS', 'submitted_at' => $now, 'updated_at' => $now], ['id' => $rec['id']]);
            $this->db->insert('clinical_review_log', ['record_id' => $rec['id'], 'action' => 'SUBMIT', 'user_id' => $actor->id, 'reason' => null, 'created_at' => $now]);
            $this->audit->log('clinical.submitted', $actor->id, 'clinical_record', $rec['uuid'], null, ['kind' => $rec['kind']], (int) $child['current_antenne_id'], $request);
            return $rec;
        });
    }

    /** Relecteur ≠ auteur : valide (→ VALIDE) ou renvoie avec motif (→ BROUILLON). */
    public function review(Actor $actor, array $ctx, string $recordUuid, bool $approve, string $reason, Request $request): array
    {
        if (!$actor->can('clinical.review')) {
            throw HttpException::forbidden();
        }
        return $this->db->transaction(function () use ($actor, $ctx, $recordUuid, $approve, $reason, $request): array {
            $child = $ctx['child'];
            $rec = $this->find($child, $recordUuid, true);
            if (!$this->access->canReadRecord($actor, $ctx['mode'], $rec)) {
                throw HttpException::notFound();
            }
            if ((int) $rec['author_id'] === $actor->id) {
                throw new ValidationException(['record' => 'Vous ne pouvez pas relire votre propre compte rendu.']);
            }
            if ($rec['status'] !== 'SOUMIS') {
                throw new ValidationException(['record' => 'Cet écrit n\'est pas en attente de relecture.']);
            }
            $reason = trim($reason);
            if (!$approve && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
                throw new ValidationException(['reason' => 'Un motif de 5 à 255 caractères est obligatoire pour renvoyer.']);
            }
            if ($approve && mb_strlen($reason) > 255) {
                throw new ValidationException(['reason' => 'Commentaire trop long (255).']);
            }
            $now = gmdate('Y-m-d H:i:s');
            $this->db->update('clinical_records', $approve
                ? ['status' => 'VALIDE', 'validated_at' => $now, 'validated_by' => $actor->id, 'updated_at' => $now]
                : ['status' => 'BROUILLON', 'submitted_at' => null, 'updated_at' => $now], ['id' => $rec['id']]);
            $this->db->insert('clinical_review_log', ['record_id' => $rec['id'], 'action' => $approve ? 'VALIDATE' : 'RETURN', 'user_id' => $actor->id, 'reason' => $reason === '' ? null : $reason, 'created_at' => $now]);
            $this->audit->log($approve ? 'clinical.review_validated' : 'clinical.review_returned', $actor->id, 'clinical_record', $rec['uuid'], null, $approve ? ['kind' => $rec['kind']] : ['kind' => $rec['kind'], 'reason' => $reason], (int) $child['current_antenne_id'], $request);
            return $rec;
        });
    }

    /**
     * Synthèse périodique d'un enfant : FAITS agrégés (séances, présences, écrits validés lisibles par l'acteur). Aucune interprétation automatique :
     * l'analyse relève du professionnel (bilan rédigé séparément).
     * @return array<string,mixed>
     */
    public function periodSummary(Actor $actor, array $ctx, string $from, string $to, ?Request $request = null): array
    {
        $child = $ctx['child'];
        $end = gmdate('Y-m-d H:i:s', strtotime($to . ' 23:59:59 UTC'));
        $start = $from . ' 00:00:00';
        $sessions = ['PLANIFIEE' => 0, 'REALISEE' => 0, 'ANNULEE' => 0];
        foreach ($this->db->all('SELECT s.status, COUNT(*) n FROM therapy_sessions s JOIN session_participants p ON p.session_id = s.id WHERE p.child_id = ? AND s.starts_at BETWEEN ? AND ? GROUP BY s.status', [$child['id'], $start, $end]) as $r) {
            $sessions[$r['status']] = (int) $r['n'];
        }
        $presence = ['PRESENT' => 0, 'ABSENT' => 0, 'EXCUSE' => 0];
        foreach ($this->db->all("SELECT p.attendance a, COUNT(*) n FROM therapy_sessions s JOIN session_participants p ON p.session_id = s.id WHERE p.child_id = ? AND s.status = 'REALISEE' AND p.attendance IS NOT NULL AND s.starts_at BETWEEN ? AND ? GROUP BY p.attendance", [$child['id'], $start, $end]) as $r) {
            $presence[$r['a']] = (int) $r['n'];
        }
        $school = ['PRESENT' => 0, 'ABSENT' => 0, 'RETARD' => 0, 'EXCUSE' => 0];
        foreach ($this->db->all('SELECT a.status, COUNT(*) n FROM attendances a JOIN attendance_sessions s ON s.id = a.session_id WHERE a.child_id = ? AND s.att_date BETWEEN ? AND ? GROUP BY a.status', [$child['id'], $from, $to]) as $r) {
            $school[$r['status']] = (int) $r['n'];
        }
        $kinds = $this->access->readableKinds($actor, $ctx['mode']);
        $records = [];
        $byKind = [];
        if ($kinds !== []) {
            $in = implode(',', array_fill(0, count($kinds), '?'));
            foreach ($this->db->all(
                "SELECT r.* FROM clinical_records r WHERE r.child_id = ? AND r.deleted_at IS NULL AND r.status = 'VALIDE' AND r.kind IN ($in) AND (r.visibility <> 'PRIVATE' OR r.author_id = ?) AND r.occurred_at BETWEEN ? AND ? ORDER BY r.occurred_at LIMIT 300",
                array_merge([$child['id']], $kinds, [$actor->id, $start, $end])
            ) as $r) {
                $c = $this->open($r['content_enc']);
                $byKind[$r['kind']] = ($byKind[$r['kind']] ?? 0) + 1;
                $records[] = ['uuid' => $r['uuid'], 'kind' => $r['kind'], 'occurred_at' => $r['occurred_at'], 'title' => (string) ($c['title'] ?? ''),
                    'progress' => (string) ($c['progress'] ?? ''), 'difficulties' => (string) ($c['difficulties'] ?? ''), 'recommendations' => (string) ($c['recommendations'] ?? '')];
            }
        }
        $this->access->logAccess($actor, (int) $child['id'], 'clinical.summary', $from . '/' . $to, $request?->ip());
        return ['from' => $from, 'to' => $to, 'sessions' => $sessions, 'presence' => $presence, 'school' => $school, 'records' => $records, 'by_kind' => $byKind];
    }

    /** @return array{0:string,1:string} [début, fin] d'une période (mois, trimestre, année) contenant la date de référence */
    public static function periodBounds(string $preset, string $ref): array
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $ref) ?: new \DateTimeImmutable('today', new \DateTimeZone('UTC'));
        $y = (int) $d->format('Y');
        $m = (int) $d->format('n');
        return match ($preset) {
            'week' => [$d->modify('monday this week')->format('Y-m-d'), $d->modify('sunday this week')->format('Y-m-d')],
            'quarter' => [sprintf('%04d-%02d-01', $y, (int) (floor(($m - 1) / 3) * 3 + 1)), (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, (int) (floor(($m - 1) / 3) * 3 + 1))))->modify('+3 months -1 day')->format('Y-m-d')],
            'year' => [sprintf('%04d-01-01', $y), sprintf('%04d-12-31', $y)],
            default => [sprintf('%04d-%02d-01', $y, $m), $d->modify('last day of this month')->format('Y-m-d')],
        };
    }

    /** @return list<array<string,mixed>> écrits en attente de relecture dans le périmètre (hors les siens) */
    public function reviewQueue(Actor $actor, ?Request $request = null): array
    {
        if (!$actor->can('clinical.review')) {
            throw HttpException::forbidden();
        }
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        $rows = $this->db->all(
            "SELECT r.uuid, r.kind, r.submitted_at, r.content_enc, c.uuid AS child_uuid, c.matricule, c.last_name, c.first_name, u.display_name AS author
             FROM clinical_records r JOIN children c ON c.id = r.child_id JOIN users u ON u.id = r.author_id
             WHERE $cond AND r.status = 'SOUMIS' AND r.deleted_at IS NULL AND r.author_id <> ? ORDER BY r.submitted_at LIMIT 100",
            array_merge($p, [$actor->id])
        );
        foreach ($rows as &$r) {
            $r['title'] = $this->open($r['content_enc'])['title'] ?? '';
            unset($r['content_enc']);
        }
        return $rows;
    }

    public function deleteDraft(Actor $actor, array $child, string $recordUuid, Request $request): void
    {
        $rec = $this->find($child, $recordUuid);
        $this->assertOwnDraft($actor, $rec);
        $this->db->update('clinical_records', ['deleted_at' => gmdate('Y-m-d H:i:s')], ['id' => $rec['id']]);
        $this->audit->log('clinical.draft_deleted', $actor->id, 'clinical_record', $rec['uuid'], null, ['kind' => $rec['kind']], (int) $child['current_antenne_id'], $request);
    }

    public function addAddendum(Actor $actor, array $child, string $recordUuid, string $text, Request $request): void
    {
        $rec = $this->find($child, $recordUuid);
        if ((int) $rec['author_id'] !== $actor->id || !$this->access->canWriteKind($actor, $rec['kind'])) {
            throw HttpException::forbidden();
        }
        if ($rec['status'] !== 'VALIDE') {
            throw new ValidationException(['text' => 'Un addendum ne s\'ajoute qu\'à un écrit validé.']);
        }
        $text = trim($text);
        if (mb_strlen($text) < 5 || mb_strlen($text) > 10000) {
            throw new ValidationException(['text' => 'Addendum de 5 à 10 000 caractères.']);
        }
        $uuid = Uuid::v4();
        $this->db->insert('clinical_record_addenda', ['uuid' => $uuid, 'record_id' => $rec['id'], 'author_id' => $actor->id, 'content_enc' => $this->seal(['text' => $text]), 'created_at' => gmdate('Y-m-d H:i:s')]);
        $this->audit->log('clinical.addendum', $actor->id, 'clinical_record', $rec['uuid'], null, ['addendum' => $uuid], (int) $child['current_antenne_id'], $request);
    }

    /** Partage explicite au portail parent (ou retrait). Acte réservé à l'auteur, motivé, tracé. */
    public function setParentSharing(Actor $actor, array $child, string $recordUuid, bool $share, string $reason, Request $request): void
    {
        $this->db->transaction(function () use ($actor, $child, $recordUuid, $share, $reason, $request): void {
            $rec = $this->find($child, $recordUuid, true);
            if ((int) $rec['author_id'] !== $actor->id || !$actor->can('clinical.share')) {
                throw HttpException::forbidden();
            }
            if ($rec['kind'] === 'MEDICAL') {
                throw new ValidationException(['record' => 'Une donnée médicale ne se partage pas depuis le dossier de suivi.']);
            }
            if ($rec['status'] !== 'VALIDE') {
                throw new ValidationException(['record' => 'Seul un écrit validé peut être partagé.']);
            }
            $reason = trim($reason);
            if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
                throw new ValidationException(['reason' => 'Un motif de 5 à 255 caractères est obligatoire.']);
            }
            $to = $share ? 'PARENT' : 'TEAM';
            if ($rec['visibility'] === $to) {
                throw new ValidationException(['record' => 'Visibilité inchangée.']);
            }
            $now = gmdate('Y-m-d H:i:s');
            $this->db->update('clinical_records', ['visibility' => $to, 'shared_by' => $share ? $actor->id : null, 'shared_at' => $share ? $now : null, 'updated_at' => $now], ['id' => $rec['id']]);
            $this->db->insert('clinical_visibility_log', ['record_id' => $rec['id'], 'from_visibility' => $rec['visibility'], 'to_visibility' => $to, 'changed_by' => $actor->id, 'reason' => $reason, 'changed_at' => $now]);
            $this->audit->log($share ? 'clinical.shared_parent' : 'clinical.unshared_parent', $actor->id, 'clinical_record', $rec['uuid'], ['visibility' => $rec['visibility']], ['visibility' => $to, 'reason' => $reason], (int) $child['current_antenne_id'], $request);
        });
    }

    /** Médical : liste (déchiffrée) après saisie d'un motif ; consultation journalisée avec le motif. @return list<array<string,mixed>> */
    public function medicalList(Actor $actor, array $ctx, string $purpose, ?Request $request = null): array
    {
        if (!$this->access->canReadMedical($actor, $ctx['mode'])) {
            throw HttpException::forbidden();
        }
        if (mb_strlen(trim($purpose)) < 5) {
            throw new ValidationException(['purpose' => 'Un motif d\'accès (5 caractères minimum) est obligatoire.']);
        }
        $rows = $this->db->all(
            "SELECT r.*, u.display_name AS author FROM clinical_records r JOIN users u ON u.id = r.author_id
             WHERE r.child_id = ? AND r.kind = 'MEDICAL' AND r.deleted_at IS NULL AND (r.status = 'VALIDE' OR r.author_id = ?)
             ORDER BY r.occurred_at DESC, r.id DESC LIMIT 100",
            [$ctx['child']['id'], $actor->id]
        );
        foreach ($rows as &$r) {
            $r['content'] = $this->open($r['content_enc']);
            unset($r['content_enc']);
        }
        $this->access->logAccess($actor, (int) $ctx['child']['id'], 'clinical.medical.list.' . $ctx['mode'], trim($purpose), $request?->ip());
        return $rows;
    }

    /** Re-chiffre tout le contenu clinique avec la clé courante (rotation). @return int nombre de lignes rechiffrées */
    public function rotateKeys(): int
    {
        $n = 0;
        foreach ([['clinical_records', 'content_enc'], ['clinical_record_addenda', 'content_enc'], ['ppa', 'summary_enc'], ['ppa_objectives', 'description_enc']] as [$table, $col]) {
            foreach ($this->db->all("SELECT id, $col AS v FROM $table WHERE $col IS NOT NULL") as $row) {
                if ($this->crypto->needsRotation($row['v'])) {
                    $this->db->update($table, [$col => $this->crypto->encrypt($this->crypto->decrypt($row['v'], self::PURPOSE), self::PURPOSE)], ['id' => $row['id']]);
                    $n++;
                }
            }
        }
        return $n;
    }
}
