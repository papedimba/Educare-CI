<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;

/** Équipe de prise en charge : base de l'accès clinique par enfant. Affectations historisées, jamais supprimées. */
final class CareTeamService
{
    public const ROLES = [
        'REFERENT' => 'Référent', 'EDUCATEUR' => 'Éducateur spécialisé', 'PSYCHOLOGUE' => 'Psychologue', 'ORTHOPHONISTE' => 'Orthophoniste',
        'PSYCHOMOTRICIEN' => 'Psychomotricien', 'ERGOTHERAPEUTE' => 'Ergothérapeute', 'KINESITHERAPEUTE' => 'Kinésithérapeute',
        'INFIRMIER' => 'Personnel infirmier', 'ENSEIGNANT' => 'Enseignant', 'PEDAGOGIQUE' => 'Responsable pédagogique',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly AccessControl $access,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function members(int $childId, bool $activeOnly = true): array
    {
        return $this->db->all(
            'SELECT t.uuid, t.role_in_care, t.valid_from, t.valid_to, t.end_reason, u.display_name, u.uuid AS user_uuid
             FROM child_care_team t JOIN users u ON u.id = t.user_id WHERE t.child_id = ?' . ($activeOnly ? ' AND t.valid_to IS NULL' : '') . ' ORDER BY t.valid_to IS NOT NULL, u.display_name',
            [$childId]
        );
    }

    /** Professionnels pouvant être affectés : actifs, personnel, périmètre couvrant l'antenne, permission de suivi. @return list<array<string,mixed>> */
    public function candidates(array $child): array
    {
        $out = [];
        $rows = $this->db->all("SELECT id, uuid, display_name FROM users WHERE status = 'ACTIVE' AND user_type = 'STAFF' ORDER BY display_name LIMIT 500");
        $have = array_column($this->members((int) $child['id']), 'user_uuid');
        foreach ($rows as $u) {
            if (in_array($u['uuid'], $have, true)) {
                continue;
            }
            if ($this->eligible((int) $u['id'], (int) $child['current_antenne_id'])) {
                $out[] = ['uuid' => $u['uuid'], 'display_name' => $u['display_name']];
            }
        }
        return $out;
    }

    private function eligible(int $userId, int $antenneId): bool
    {
        return $this->access->scopeFor($userId)->allows($antenneId) && $this->access->can($userId, 'clinical.view');
    }

    public function add(Actor $actor, string $childUuid, string $userUuid, string $role, Request $request): void
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $errors = [];
        if (!isset(self::ROLES[$role])) {
            $errors['role'] = 'Rôle dans l\'équipe invalide.';
        }
        $user = $this->db->one("SELECT id, uuid, status, user_type FROM users WHERE uuid = ?", [$userUuid]);
        if ($user === null || $user['status'] !== 'ACTIVE' || $user['user_type'] !== 'STAFF' || !$this->eligible((int) $user['id'], (int) $child['current_antenne_id'])) {
            $errors['user'] = 'Professionnel invalide : compte actif, rattaché à cette antenne et autorisé au suivi requis.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $this->db->transaction(function () use ($actor, $child, $user, $role, $request): void {
            if ((int) $this->db->value('SELECT COUNT(*) FROM child_care_team WHERE child_id = ? AND user_id = ? AND valid_to IS NULL', [$child['id'], $user['id']]) > 0) {
                throw new ValidationException(['user' => 'Ce professionnel fait déjà partie de l\'équipe.']);
            }
            $uuid = Uuid::v4();
            $this->db->insert('child_care_team', [
                'uuid' => $uuid, 'child_id' => $child['id'], 'user_id' => $user['id'], 'role_in_care' => $role,
                'valid_from' => gmdate('Y-m-d H:i:s'), 'active_key' => 1, 'added_by' => $actor->id,
            ]);
            $this->audit->log('careteam.added', $actor->id, 'child', $child['uuid'], null, ['user' => $user['uuid'], 'role' => $role, 'self' => (int) $user['id'] === $actor->id], (int) $child['current_antenne_id'], $request);
        });
    }

    public function end(Actor $actor, string $childUuid, string $memberUuid, string $reason, Request $request): void
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $m = $this->db->one('SELECT * FROM child_care_team WHERE uuid = ? AND child_id = ?', [$memberUuid, $child['id']]) ?? throw HttpException::notFound();
        $reason = trim($reason);
        if ($m['valid_to'] !== null) {
            throw new ValidationException(['member' => 'Cette affectation est déjà close.']);
        }
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 255) {
            throw new ValidationException(['reason' => 'Un motif (3 à 255 caractères) est obligatoire.']);
        }
        $this->db->execute('UPDATE child_care_team SET valid_to = ?, active_key = NULL, end_reason = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), $reason, $m['id']]);
        $this->audit->log('careteam.ended', $actor->id, 'child', $child['uuid'], null, ['member' => $memberUuid, 'reason' => $reason], (int) $child['current_antenne_id'], $request);
    }

    /** Enfants d'un professionnel (équipe active), dans le périmètre. @return list<array<string,mixed>> */
    public function childrenOf(Actor $actor): array
    {
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        return $this->db->all(
            "SELECT c.uuid, c.matricule, c.last_name, c.first_name, c.birth_date, t.role_in_care
             FROM child_care_team t JOIN children c ON c.id = t.child_id
             WHERE t.user_id = ? AND t.valid_to IS NULL AND c.status IN ('ADMIS','INSCRIT') AND $cond ORDER BY c.last_name, c.first_name",
            array_merge([$actor->id], $p)
        );
    }
}
