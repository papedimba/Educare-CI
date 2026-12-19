<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;

/** Accès exceptionnel : 4 h maximum, motif obligatoire, journalisé et relu par la direction. Lecture seule. */
final class BreakGlassService
{
    public const DURATION = 4 * 3600;

    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly ClinicalAccess $access,
        private readonly AuditLogger $audit,
    ) {
    }

    public function request(Actor $actor, string $childUuid, string $reason, Request $request): void
    {
        if (!$actor->can('clinical.breakglass')) {
            throw HttpException::forbidden();
        }
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $reason = trim($reason);
        if (mb_strlen($reason) < 15 || mb_strlen($reason) > 500) {
            throw new ValidationException(['reason' => 'Décrivez la situation d\'urgence (15 à 500 caractères).']);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('break_glass_grants', [
            'uuid' => $uuid, 'user_id' => $actor->id, 'child_id' => $child['id'], 'reason' => $reason,
            'granted_at' => $now, 'expires_at' => gmdate('Y-m-d H:i:s', time() + self::DURATION),
        ]);
        $this->access->logAccess($actor, (int) $child['id'], 'breakglass.granted', $reason, $request->ip());
        $this->audit->log('breakglass.granted', $actor->id, 'child', $child['uuid'], null, ['grant' => $uuid, 'reason' => $reason], (int) $child['current_antenne_id'], $request);
    }

    /** @return list<array<string,mixed>> accès exceptionnels récents dans le périmètre du relecteur */
    public function recent(Actor $actor): array
    {
        if (!$actor->can('clinical.breakglass.review')) {
            throw HttpException::forbidden();
        }
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        return $this->db->all(
            "SELECT g.uuid, g.reason, g.granted_at, g.expires_at, g.reviewed_at, u.display_name AS user_name, c.matricule, c.last_name, c.first_name
             FROM break_glass_grants g JOIN users u ON u.id = g.user_id JOIN children c ON c.id = g.child_id
             WHERE $cond ORDER BY g.reviewed_at IS NOT NULL, g.granted_at DESC LIMIT 200",
            $p
        );
    }

    public function review(Actor $actor, string $grantUuid, Request $request): void
    {
        if (!$actor->can('clinical.breakglass.review')) {
            throw HttpException::forbidden();
        }
        $g = $this->db->one('SELECT g.*, c.current_antenne_id FROM break_glass_grants g JOIN children c ON c.id = g.child_id WHERE g.uuid = ?', [$grantUuid]);
        if ($g === null || !$actor->scope->allows((int) $g['current_antenne_id'])) {
            throw HttpException::notFound();
        }
        if ((int) $g['user_id'] === $actor->id) {
            throw HttpException::forbidden(); // on ne relit pas son propre accès
        }
        $this->db->update('break_glass_grants', ['reviewed_by' => $actor->id, 'reviewed_at' => gmdate('Y-m-d H:i:s')], ['id' => $g['id']]);
        $this->audit->log('breakglass.reviewed', $actor->id, 'break_glass_grant', $grantUuid, null, null, (int) $g['current_antenne_id'], $request);
    }
}
