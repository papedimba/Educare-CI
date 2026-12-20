<?php
declare(strict_types=1);

namespace App\Services\Boarding;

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
 * Rapports d'internat destinés aux parents : brouillon (éducateur) → soumission → relecture par une AUTRE personne habilitée
 * (validation ou renvoi motivé) → publication aux parents par un acte motivé et retirable. Contenu chiffré (finalité « boarding »).
 */
final class BoardingReportService
{
    public const FIELDS = ['summary' => 'Vie quotidienne à l\'internat', 'progress' => 'Progrès constatés', 'difficulties' => 'Difficultés rencontrées', 'recommendations' => 'Recommandations pour la famille'];
    public const STATUSES = ['BROUILLON' => 'Brouillon', 'SOUMIS' => 'À relire', 'VALIDE' => 'Validé'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {
    }

    /** @return list<array<string,mixed>> brouillons : seulement les siens ; soumis et validés : aux relecteurs ; auteurs : leurs propres rapports */
    public function list(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('r.antenne_id');
        $rows = $this->db->all(
            "SELECT r.uuid, r.status, r.period_start, r.period_end, r.published_at, r.author_id, c.matricule, c.first_name, c.last_name, u.display_name AS author
             FROM boarding_reports r JOIN children c ON c.id = r.child_id JOIN users u ON u.id = r.author_id
             WHERE $cond ORDER BY FIELD(r.status, 'SOUMIS', 'BROUILLON', 'VALIDE'), r.period_end DESC LIMIT 300",
            $p
        );
        return array_values(array_filter($rows, fn (array $r): bool => $this->visible($actor, $r)));
    }

    /** Période proposée par défaut : le mois en cours, sans remonter avant l'entrée de l'enfant. @return array{period_start:string,period_end:string} */
    public function defaultPeriod(Actor $actor, string $admissionUuid): array
    {
        $this->need($actor, 'boarding.report');
        $a = $this->admission($actor, $admissionUuid);
        return ['period_start' => max(gmdate('Y-m-01'), (string) $a['start_date']), 'period_end' => gmdate('Y-m-d')];
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, string $admissionUuid, array $in, Request $request): string
    {
        $this->need($actor, 'boarding.report');
        $a = $this->admission($actor, $admissionUuid);
        [$start, $end] = $this->period($in, (string) $a['start_date']);
        $content = $this->content($in);
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('boarding_reports', [
            'uuid' => $uuid, 'admission_id' => $a['id'], 'child_id' => $a['child_id'], 'antenne_id' => $a['antenne_id'], 'period_start' => $start, 'period_end' => $end,
            'content_enc' => $this->crypto->encrypt(json_encode($content, JSON_UNESCAPED_UNICODE), BoardingService::PURPOSE), 'status' => 'BROUILLON', 'author_id' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->audit->log('boarding.report_created', $actor->id, 'boarding_report', $uuid, null, ['period' => "$start/$end"], (int) $a['antenne_id'], $request);
        return $uuid;
    }

    /** @return array<string,mixed> rapport + contenu + historique ; 404 si non visible */
    public function find(Actor $actor, string $uuid): array
    {
        $r = $this->db->one(
            'SELECT r.*, c.uuid AS child_uuid, c.matricule, c.first_name, c.last_name, u.display_name AS author, a.uuid AS admission_uuid
             FROM boarding_reports r JOIN children c ON c.id = r.child_id JOIN users u ON u.id = r.author_id JOIN boarding_admissions a ON a.id = r.admission_id WHERE r.uuid = ?',
            [$uuid]
        );
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id']) || !$this->visible($actor, $r)) {
            throw HttpException::notFound();
        }
        $r['content'] = $this->open((string) $r['content_enc']);
        unset($r['content_enc']);
        $r['log'] = $this->db->all('SELECT l.action, l.reason, l.created_at, u.display_name FROM boarding_report_log l JOIN users u ON u.id = l.user_id WHERE l.report_id = ? ORDER BY l.id', [$r['id']]);
        return $r;
    }

    /** @param array<string,mixed> $in */
    public function update(Actor $actor, string $uuid, array $in, Request $request): void
    {
        $r = $this->own($actor, $uuid);
        [$start, $end] = $this->period($in, $this->db->value('SELECT start_date FROM boarding_admissions WHERE id = ?', [$r['admission_id']]));
        $this->db->update('boarding_reports', [
            'period_start' => $start, 'period_end' => $end, 'content_enc' => $this->crypto->encrypt(json_encode($this->content($in), JSON_UNESCAPED_UNICODE), BoardingService::PURPOSE), 'updated_at' => gmdate('Y-m-d H:i:s'),
        ], ['id' => $r['id']]);
        $this->audit->log('boarding.report_updated', $actor->id, 'boarding_report', $uuid, null, null, (int) $r['antenne_id'], $request);
    }

    public function submit(Actor $actor, string $uuid, Request $request): void
    {
        $r = $this->own($actor, $uuid);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($r, $actor, $now): void {
            $this->db->update('boarding_reports', ['status' => 'SOUMIS', 'submitted_at' => $now, 'updated_at' => $now], ['id' => $r['id']]);
            $this->db->insert('boarding_report_log', ['report_id' => $r['id'], 'action' => 'SUBMIT', 'user_id' => $actor->id, 'reason' => null, 'created_at' => $now]);
        });
        $this->audit->log('boarding.report_submitted', $actor->id, 'boarding_report', $uuid, null, null, (int) $r['antenne_id'], $request);
        $this->notifications->notifyPermissionHolders('boarding.review', (int) $r['antenne_id'], 'Rapport d\'internat à relire', 'Un rapport d\'internat attend votre relecture.', '/boarding/reports/' . $uuid, $actor->id);
    }

    public function review(Actor $actor, string $uuid, bool $approve, string $reason, Request $request): void
    {
        $this->need($actor, 'boarding.review');
        $r = $this->db->one('SELECT * FROM boarding_reports WHERE uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        if ((int) $r['author_id'] === $actor->id) {
            throw new HttpException(403, 'On ne relit pas son propre rapport.');
        }
        if ($r['status'] !== 'SOUMIS') {
            throw new ValidationException(['report' => 'Ce rapport n\'est pas en attente de relecture.']);
        }
        $reason = trim($reason);
        if (!$approve && (mb_strlen($reason) < 5 || mb_strlen($reason) > 255)) {
            throw new ValidationException(['reason' => 'Motif du renvoi : 5 à 255 caractères.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($r, $actor, $approve, $reason, $now): void {
            $this->db->update('boarding_reports', $approve
                ? ['status' => 'VALIDE', 'validated_by' => $actor->id, 'validated_at' => $now, 'updated_at' => $now]
                : ['status' => 'BROUILLON', 'submitted_at' => null, 'updated_at' => $now], ['id' => $r['id']]);
            $this->db->insert('boarding_report_log', ['report_id' => $r['id'], 'action' => $approve ? 'VALIDATE' : 'RETURN', 'user_id' => $actor->id, 'reason' => $approve ? null : $reason, 'created_at' => $now]);
        });
        $this->audit->log($approve ? 'boarding.report_validated' : 'boarding.report_returned', $actor->id, 'boarding_report', $uuid, null, null, (int) $r['antenne_id'], $request);
        $this->notifications->notifyUser((int) $r['author_id'], $approve ? 'Rapport d\'internat validé' : 'Rapport d\'internat renvoyé', $approve ? 'Votre rapport a été validé.' : 'Votre rapport a été renvoyé avec un motif : corrigez-le puis soumettez-le à nouveau.', '/boarding/reports/' . $uuid);
    }

    /** Publication (ou retrait) aux parents : acte motivé, réservé aux relecteurs, après validation. */
    public function publish(Actor $actor, string $uuid, bool $publish, string $reason, Request $request): void
    {
        $this->need($actor, 'boarding.review');
        $r = $this->db->one('SELECT r.*, c.uuid AS child_uuid FROM boarding_reports r JOIN children c ON c.id = r.child_id WHERE r.uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id'])) {
            throw HttpException::notFound();
        }
        if ($r['status'] !== 'VALIDE') {
            throw new ValidationException(['report' => 'Seul un rapport validé peut être publié.']);
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Motif de 5 à 255 caractères.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($r, $actor, $publish, $reason, $now): void {
            $this->db->update('boarding_reports', $publish
                ? ['published_by' => $actor->id, 'published_at' => $now, 'publish_reason' => $reason, 'updated_at' => $now]
                : ['published_by' => null, 'published_at' => null, 'publish_reason' => null, 'updated_at' => $now], ['id' => $r['id']]);
            $this->db->insert('boarding_report_log', ['report_id' => $r['id'], 'action' => 'PUBLISH', 'user_id' => $actor->id, 'reason' => ($publish ? '' : 'RETRAIT : ') . $reason, 'created_at' => $now]);
        });
        $this->audit->log($publish ? 'boarding.report_published' : 'boarding.report_unpublished', $actor->id, 'boarding_report', $uuid, null, ['reason' => $reason], (int) $r['antenne_id'], $request);
        if ($publish) {
            $this->notifications->notifyGuardiansOfChild((int) $r['child_id'], 'Nouveau rapport de l\'internat', 'Un rapport de l\'internat est disponible dans votre espace parent.', '/portal/children/' . $r['child_uuid'] . '/boarding', 'portal.boarding.view');
        }
    }

    // ---------- interne ----------

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    /** @param array<string,mixed> $r */
    private function visible(Actor $actor, array $r): bool
    {
        if ((int) $r['author_id'] === $actor->id) {
            return true;
        }
        return $actor->can('boarding.review') && $r['status'] !== 'BROUILLON';
    }

    /** @return array<string,mixed> */
    private function admission(Actor $actor, string $uuid): array
    {
        $a = $this->db->one("SELECT * FROM boarding_admissions WHERE uuid = ?", [$uuid]);
        if ($a === null || !$actor->scope->allows((int) $a['antenne_id'])) {
            throw HttpException::notFound();
        }
        return $a;
    }

    /** Rapport modifiable par son seul auteur, tant qu'il est en brouillon. @return array<string,mixed> */
    private function own(Actor $actor, string $uuid): array
    {
        $this->need($actor, 'boarding.report');
        $r = $this->db->one('SELECT * FROM boarding_reports WHERE uuid = ?', [$uuid]);
        if ($r === null || !$actor->scope->allows((int) $r['antenne_id']) || (int) $r['author_id'] !== $actor->id) {
            throw HttpException::notFound();
        }
        if ($r['status'] !== 'BROUILLON') {
            throw new ValidationException(['report' => 'Seul un brouillon peut être modifié ou soumis.']);
        }
        return $r;
    }

    /** @param array<string,mixed> $in @return array{0:string,1:string} */
    private function period(array $in, string $admissionStart): array
    {
        $s = (string) ($in['period_start'] ?? '');
        $e = (string) ($in['period_end'] ?? '');
        foreach ([$s, $e] as $d) {
            $x = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
            if ($x === false || $x->format('Y-m-d') !== $d) {
                throw new ValidationException(['period_start' => 'Période invalide.']);
            }
        }
        if ($e < $s || $e > gmdate('Y-m-d') || $s < $admissionStart || strtotime($e) - strtotime($s) > 93 * 86400) {
            throw new ValidationException(['period_start' => 'Période incohérente (fin après début, pas dans le futur, après l\'entrée, 3 mois maximum).']);
        }
        return [$s, $e];
    }

    /** @param array<string,mixed> $in @return array<string,string> */
    private function content(array $in): array
    {
        $out = [];
        foreach (array_keys(self::FIELDS) as $f) {
            $out[$f] = trim((string) ($in[$f] ?? ''));
            if (mb_strlen($out[$f]) > 3000) {
                throw new ValidationException([$f => 'Limité à 3000 caractères.']);
            }
        }
        if ($out['summary'] === '') {
            throw new ValidationException(['summary' => 'La vie quotidienne à l\'internat est obligatoire.']);
        }
        return $out;
    }

    /** @return array<string,string> */
    public function open(string $enc): array
    {
        $d = json_decode($this->crypto->decrypt($enc, BoardingService::PURPOSE), true);
        return array_merge(array_fill_keys(array_keys(self::FIELDS), ''), is_array($d) ? $d : []);
    }
}
