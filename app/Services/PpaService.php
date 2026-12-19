<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;

/** PPA versionné : une version active à la fois ; la validation archive la précédente ; une version active n'est plus éditable. */
final class PpaService
{
    public const DOMAINS = [
        'COMMUNICATION' => 'Communication et langage', 'INTERACTION' => 'Interactions sociales', 'AUTONOMIE' => 'Autonomie',
        'COGNITIF' => 'Apprentissages cognitifs', 'MOTRICITE' => 'Motricité', 'COMPORTEMENT' => 'Comportement et régulation',
        'SENSORIEL' => 'Particularités sensorielles', 'SCOLAIRE' => 'Projet scolaire',
    ];
    public const OBJ_STATUS = ['EN_COURS' => 'En cours', 'ATTEINT' => 'Atteint', 'ABANDONNE' => 'Abandonné'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly ClinicalAccess $access,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return list<array<string,mixed>> versions (la plus récente d'abord), avec objectifs déchiffrés */
    public function versions(array $child): array
    {
        $rows = $this->db->all('SELECT p.*, u.display_name AS creator, v.display_name AS validator FROM ppa p JOIN users u ON u.id = p.created_by LEFT JOIN users v ON v.id = p.validated_by WHERE p.child_id = ? ORDER BY p.version DESC', [$child['id']]);
        foreach ($rows as &$p) {
            $p['summary'] = $p['summary_enc'] === null ? '' : $this->crypto->decrypt($p['summary_enc'], ClinicalService::PURPOSE);
            unset($p['summary_enc']);
            $p['objectives'] = array_map(function (array $o): array {
                $o['description'] = $this->crypto->decrypt($o['description_enc'], ClinicalService::PURPOSE);
                unset($o['description_enc']);
                return $o;
            }, $this->db->all('SELECT * FROM ppa_objectives WHERE ppa_id = ? ORDER BY id', [$p['id']]));
        }
        return $rows;
    }

    private function mustBeTeam(Actor $actor): void
    {
        if (!$actor->can('ppa.create')) {
            throw HttpException::forbidden();
        }
    }

    /** @param array<string,mixed> $in */
    public function createDraft(Actor $actor, array $child, array $in, Request $request): string
    {
        $this->mustBeTeam($actor);
        $e = [];
        $start = (string) ($in['start_date'] ?? '');
        $review = (string) ($in['review_date'] ?? '');
        foreach (['start_date' => $start, 'review_date' => $review] as $k => $v) {
            if (\DateTimeImmutable::createFromFormat('!Y-m-d', $v) === false) {
                $e[$k] = 'Date invalide (AAAA-MM-JJ).';
            }
        }
        if ($e === [] && $review <= $start) {
            $e['review_date'] = 'La date de revue doit suivre la date de début.';
        }
        $summary = trim((string) ($in['summary'] ?? ''));
        if (mb_strlen($summary) > 10000) {
            $e['summary'] = 'Synthèse trop longue.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($actor, $child, $start, $review, $summary, $uuid, $request): void {
            $this->db->one('SELECT id FROM children WHERE id = ? FOR UPDATE', [$child['id']]); // sérialise les versions d'un même enfant
            if ((int) $this->db->value("SELECT COUNT(*) FROM ppa WHERE child_id = ? AND status = 'BROUILLON'", [$child['id']]) > 0) {
                throw new ValidationException(['ppa' => 'Un brouillon de PPA existe déjà pour cet enfant.']);
            }
            $version = 1 + (int) $this->db->value('SELECT COALESCE(MAX(version), 0) FROM ppa WHERE child_id = ?', [$child['id']]);
            $prev = $this->db->value("SELECT id FROM ppa WHERE child_id = ? AND status = 'ACTIF'", [$child['id']]);
            $this->db->insert('ppa', [
                'uuid' => $uuid, 'child_id' => $child['id'], 'version' => $version, 'status' => 'BROUILLON', 'start_date' => $start, 'review_date' => $review,
                'summary_enc' => $summary === '' ? null : $this->crypto->encrypt($summary, ClinicalService::PURPOSE),
                'created_by' => $actor->id, 'supersedes_id' => $prev ?: null, 'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->audit->log('ppa.created', $actor->id, 'ppa', $uuid, null, ['child' => $child['uuid'], 'version' => $version], (int) $child['current_antenne_id'], $request);
        });
        return $uuid;
    }

    /** @return array<string,mixed> */
    private function find(array $child, string $uuid): array
    {
        return $this->db->one('SELECT * FROM ppa WHERE uuid = ? AND child_id = ?', [$uuid, $child['id']]) ?? throw HttpException::notFound();
    }

    /** @param array<string,mixed> $in */
    public function addObjective(Actor $actor, array $child, string $ppaUuid, array $in, Request $request): void
    {
        $this->mustBeTeam($actor);
        $ppa = $this->find($child, $ppaUuid);
        if ($ppa['status'] !== 'BROUILLON') {
            throw new ValidationException(['ppa' => 'Seul un brouillon est modifiable : créez une nouvelle version.']);
        }
        $e = [];
        $domain = (string) ($in['domain'] ?? '');
        $desc = trim((string) ($in['description'] ?? ''));
        $target = trim((string) ($in['target_date'] ?? ''));
        $parentText = trim((string) ($in['parent_visible_text'] ?? ''));
        if (!isset(self::DOMAINS[$domain])) {
            $e['domain'] = 'Domaine invalide.';
        }
        if ($desc === '' || mb_strlen($desc) > 5000) {
            $e['description'] = 'Description obligatoire (5000 caractères maximum).';
        }
        if ($target !== '' && \DateTimeImmutable::createFromFormat('!Y-m-d', $target) === false) {
            $e['target_date'] = 'Date invalide.';
        }
        if (mb_strlen($parentText) > 500) {
            $e['parent_visible_text'] = '500 caractères maximum.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        $uuid = Uuid::v4();
        $this->db->insert('ppa_objectives', [
            'uuid' => $uuid, 'ppa_id' => $ppa['id'], 'domain' => $domain, 'description_enc' => $this->crypto->encrypt($desc, ClinicalService::PURPOSE),
            'target_date' => $target === '' ? null : $target, 'parent_visible_text' => $parentText === '' ? null : $parentText, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('ppa.objective_added', $actor->id, 'ppa', $ppa['uuid'], null, ['objective' => $uuid, 'domain' => $domain], (int) $child['current_antenne_id'], $request);
    }

    public function setObjectiveStatus(Actor $actor, array $child, string $ppaUuid, string $objUuid, string $status, Request $request): void
    {
        $this->mustBeTeam($actor);
        $ppa = $this->find($child, $ppaUuid);
        if ($ppa['status'] === 'ARCHIVE' || !isset(self::OBJ_STATUS[$status])) {
            throw new ValidationException(['status' => 'Statut ou version invalide.']);
        }
        $n = $this->db->update('ppa_objectives', ['status' => $status], ['uuid' => $objUuid, 'ppa_id' => $ppa['id']]);
        if ($n === 0) {
            $exists = $this->db->value('SELECT COUNT(*) FROM ppa_objectives WHERE uuid = ? AND ppa_id = ?', [$objUuid, $ppa['id']]);
            if (!$exists) {
                throw HttpException::notFound();
            }
        }
        $this->audit->log('ppa.objective_status', $actor->id, 'ppa', $ppa['uuid'], null, ['objective' => $objUuid, 'status' => $status], (int) $child['current_antenne_id'], $request);
    }

    public function activate(Actor $actor, array $child, string $ppaUuid, Request $request): void
    {
        if (!$actor->can('ppa.validate')) {
            throw HttpException::forbidden();
        }
        $this->db->transaction(function () use ($actor, $child, $ppaUuid, $request): void {
            $this->db->one('SELECT id FROM children WHERE id = ? FOR UPDATE', [$child['id']]);
            $ppa = $this->find($child, $ppaUuid);
            if ($ppa['status'] !== 'BROUILLON') {
                throw new ValidationException(['ppa' => 'Seul un brouillon peut être activé.']);
            }
            if ((int) $this->db->value('SELECT COUNT(*) FROM ppa_objectives WHERE ppa_id = ?', [$ppa['id']]) === 0) {
                throw new ValidationException(['ppa' => 'Un PPA doit comporter au moins un objectif.']);
            }
            $this->db->execute("UPDATE ppa SET status = 'ARCHIVE', active_key = NULL WHERE child_id = ? AND status = 'ACTIF'", [$child['id']]);
            $this->db->update('ppa', ['status' => 'ACTIF', 'active_key' => 1, 'validated_by' => $actor->id, 'validated_at' => gmdate('Y-m-d H:i:s')], ['id' => $ppa['id']]);
            $this->audit->log('ppa.activated', $actor->id, 'ppa', $ppa['uuid'], null, ['version' => (int) $ppa['version']], (int) $child['current_antenne_id'], $request);
        });
    }
}
