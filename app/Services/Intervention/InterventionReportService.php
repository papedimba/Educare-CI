<?php
declare(strict_types=1);

namespace App\Services\Intervention;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;
use App\Services\Portal\NotificationService;

/**
 * Rapport de mission : brouillon (intervenant) → soumission → validation ou renvoi motivé par une AUTRE personne habilitée.
 * Contenu chiffré (finalité « intervention »). Un brouillon n'est lisible que de son auteur ; soumis et validés le sont des gestionnaires et relecteurs.
 */
final class InterventionReportService
{
    public const FIELDS = ['summary' => 'Déroulement de la mission', 'observations' => 'Observations (faits, sans diagnostic)', 'followup' => 'Suites à donner'];
    public const STATUSES = ['BROUILLON' => 'Brouillon', 'SOUMIS' => 'À relire', 'VALIDE' => 'Validé'];
    private const PURPOSE = 'intervention';

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly InterventionService $missions,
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

    /** Rapport lisible par l'acteur ou null. @return array<string,mixed>|null */
    public function forMission(Actor $actor, array $mission): ?array
    {
        $r = $this->db->one('SELECT r.*, u.display_name AS author_name, rv.display_name AS reviewer_name FROM school_mission_reports r JOIN users u ON u.id = r.author_id LEFT JOIN users rv ON rv.id = r.reviewed_by WHERE r.mission_id = ?', [$mission['id']]);
        if ($r === null) {
            return null;
        }
        $isAuthor = (int) $r['author_id'] === $actor->id;
        if ($r['status'] === 'BROUILLON' && !$isAuthor) {
            return null;
        }
        $r['content'] = $this->decode((string) $r['content_enc']);
        $r['is_author'] = $isAuthor;
        unset($r['content_enc']);
        return $r;
    }

    /** @return array<string,string> */
    private function decode(string $enc): array
    {
        $d = json_decode($this->crypto->decrypt($enc, self::PURPOSE), true);
        return is_array($d) ? $d : [];
    }

    /** @param array<string,mixed> $in @return array<string,string> */
    private function content(array $in): array
    {
        $out = [];
        $e = [];
        foreach (self::FIELDS as $k => $label) {
            $v = trim((string) ($in[$k] ?? ''));
            if (mb_strlen($v) > 3000) {
                $e[$k] = "$label : 3000 caractères maximum.";
            }
            $out[$k] = $v;
        }
        if ($out['summary'] === '' || mb_strlen($out['summary']) < 10) {
            $e['summary'] = 'Le déroulement est obligatoire (10 caractères minimum).';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        return $out;
    }

    /** Enregistre le brouillon (création, ou mise à jour par son auteur tant qu'il n'est pas soumis). */
    public function save(Actor $actor, string $missionUuid, array $in, Request $request): void
    {
        $this->need($actor, 'intervention.report');
        $m = $this->missions->mission($actor, $missionUuid);
        if (!$this->missions->isStaff($actor->id, (int) $m['id'])) {
            throw HttpException::forbidden();
        }
        if ($m['status'] !== 'REALISEE') {
            throw new ValidationException(['mission' => 'Le rapport se rédige une fois la mission réalisée.']);
        }
        $enc = $this->crypto->encrypt((string) json_encode($this->content($in), JSON_UNESCAPED_UNICODE), self::PURPOSE);
        $now = gmdate('Y-m-d H:i:s');
        $r = $this->db->one('SELECT * FROM school_mission_reports WHERE mission_id = ?', [$m['id']]);
        if ($r === null) {
            $uuid = Uuid::v4();
            $this->db->insert('school_mission_reports', ['uuid' => $uuid, 'mission_id' => $m['id'], 'antenne_id' => $m['antenne_id'], 'author_id' => $actor->id, 'content_enc' => $enc, 'status' => 'BROUILLON', 'created_at' => $now, 'updated_at' => $now]);
            $this->audit->log('intervention.report_created', $actor->id, 'school_report', $uuid, null, null, (int) $m['antenne_id'], $request);
            return;
        }
        if ((int) $r['author_id'] !== $actor->id) {
            throw HttpException::forbidden();
        }
        if ($r['status'] !== 'BROUILLON') {
            throw new ValidationException(['report' => 'Rapport déjà soumis ou validé : non modifiable.']);
        }
        $this->db->update('school_mission_reports', ['content_enc' => $enc, 'updated_at' => $now, 'return_reason' => null], ['id' => $r['id']]);
        $this->audit->log('intervention.report_updated', $actor->id, 'school_report', $r['uuid'], null, null, (int) $m['antenne_id'], $request);
    }

    private function load(Actor $actor, string $missionUuid): array
    {
        $m = $this->missions->mission($actor, $missionUuid);
        $r = $this->db->one('SELECT * FROM school_mission_reports WHERE mission_id = ?', [$m['id']]);
        if ($r === null) {
            throw HttpException::notFound();
        }
        return [$m, $r];
    }

    public function submit(Actor $actor, string $missionUuid, Request $request): void
    {
        $this->need($actor, 'intervention.report');
        [$m, $r] = $this->load($actor, $missionUuid);
        if ((int) $r['author_id'] !== $actor->id) {
            throw HttpException::forbidden();
        }
        if ($r['status'] !== 'BROUILLON') {
            throw new ValidationException(['report' => 'Rapport déjà soumis.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('school_mission_reports', ['status' => 'SOUMIS', 'submitted_at' => $now, 'updated_at' => $now], ['id' => $r['id']]);
        $this->audit->log('intervention.report_submitted', $actor->id, 'school_report', $r['uuid'], null, null, (int) $m['antenne_id'], $request);
        $this->notifications->notifyPermissionHolders('intervention.validate', (int) $m['antenne_id'], 'Interventions scolaires', 'Un rapport de mission attend votre relecture.', '/interventions/missions/' . $missionUuid, $actor->id);
    }

    /** Validation par une AUTRE personne que l'auteur. */
    public function validate(Actor $actor, string $missionUuid, Request $request): void
    {
        $this->need($actor, 'intervention.validate');
        [$m, $r] = $this->load($actor, $missionUuid);
        if ($r['status'] !== 'SOUMIS') {
            throw new ValidationException(['report' => 'Seul un rapport soumis se valide.']);
        }
        if ((int) $r['author_id'] === $actor->id) {
            throw new ValidationException(['report' => 'Vous ne pouvez pas valider votre propre rapport.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('school_mission_reports', ['status' => 'VALIDE', 'reviewed_by' => $actor->id, 'reviewed_at' => $now, 'return_reason' => null, 'updated_at' => $now], ['id' => $r['id']]);
        $this->audit->log('intervention.report_validated', $actor->id, 'school_report', $r['uuid'], null, null, (int) $m['antenne_id'], $request);
        $this->notifications->notifyUser((int) $r['author_id'], 'Interventions scolaires', 'Votre rapport de mission a été validé.', '/interventions/missions/' . $missionUuid);
    }

    /** Partage (ou retrait) aux parents des enfants concernés : rapport validé uniquement, acte motivé, journalisé. */
    public function share(Actor $actor, string $missionUuid, bool $share, string $reason, Request $request): void
    {
        $this->need($actor, 'intervention.share');
        [$m, $r] = $this->load($actor, $missionUuid);
        if ($r['status'] !== 'VALIDE') {
            throw new ValidationException(['report' => 'Seul un rapport validé se partage.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif : 5 à 255 caractères.']);
        }
        if ($share && (int) $this->db->value('SELECT COUNT(*) FROM school_mission_children WHERE mission_id = ?', [$m['id']]) === 0) {
            throw new ValidationException(['report' => 'Aucun enfant concerné : rien à partager aux parents.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('school_mission_reports', $share ? ['parent_visible' => 1, 'share_reason' => $reason, 'shared_by' => $actor->id, 'shared_at' => $now] : ['parent_visible' => 0, 'share_reason' => null, 'shared_by' => null, 'shared_at' => null], ['id' => $r['id']]);
        $this->audit->log($share ? 'intervention.report_shared' : 'intervention.report_unshared', $actor->id, 'school_report', $r['uuid'], null, ['reason' => $reason], (int) $m['antenne_id'], $request);
        if ($share) {
            foreach ($this->db->all('SELECT c.id, c.uuid FROM school_mission_children x JOIN children c ON c.id = x.child_id WHERE x.mission_id = ?', [$m['id']]) as $c) {
                $this->notifications->notifyGuardiansOfChild((int) $c['id'], 'Intervention scolaire', 'Un compte rendu d\'intervention scolaire est disponible dans votre espace parent.', '/portal/children/' . $c['uuid'] . '/interventions', 'portal.intervention.view');
            }
        }
    }

    /** Renvoi motivé à l'auteur. */
    public function sendBack(Actor $actor, string $missionUuid, string $reason, Request $request): void
    {
        $this->need($actor, 'intervention.validate');
        [$m, $r] = $this->load($actor, $missionUuid);
        if ($r['status'] !== 'SOUMIS') {
            throw new ValidationException(['report' => 'Seul un rapport soumis se renvoie.']);
        }
        if ((int) $r['author_id'] === $actor->id) {
            throw new ValidationException(['report' => 'Vous ne pouvez pas relire votre propre rapport.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif : 5 à 255 caractères.']);
        }
        $this->db->update('school_mission_reports', ['status' => 'BROUILLON', 'return_reason' => $reason, 'submitted_at' => null, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $r['id']]);
        $this->audit->log('intervention.report_returned', $actor->id, 'school_report', $r['uuid'], null, ['reason' => $reason], (int) $m['antenne_id'], $request);
        $this->notifications->notifyUser((int) $r['author_id'], 'Interventions scolaires', 'Votre rapport de mission a été renvoyé avec un motif.', '/interventions/missions/' . $missionUuid);
    }
}
