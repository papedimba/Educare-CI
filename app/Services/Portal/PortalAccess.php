<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Database;
use App\Exceptions\HttpException;
use App\Services\GuardianService;

/**
 * Seul point de décision d'accès du portail. Un parent n'atteint un enfant que par un lien ACTIF (child_guardians.valid_to IS NULL)
 * de SON responsable légal, et chaque information exige le droit correspondant (guardian_permissions, historisé).
 * Lien absent => 404 (on ne révèle pas l'existence de l'enfant) ; droit absent => 403.
 */
final class PortalAccess
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,mixed>|null */
    public function guardianOf(int $userId): ?array
    {
        return $this->db->one("SELECT g.* FROM guardians g JOIN users u ON u.id = g.user_id WHERE u.id = ? AND u.user_type = 'GUARDIAN' AND u.status = 'ACTIVE'", [$userId]);
    }

    /** @return list<array<string,mixed>> enfants liés (lien actif) avec leurs droits */
    public function children(int $userId): array
    {
        $g = $this->guardianOf($userId);
        if ($g === null) {
            return [];
        }
        $rows = $this->db->all(
            "SELECT cg.id AS link_id, cg.relationship, cg.has_parental_authority, cg.is_financial_responsible, cg.restriction_note,
                    c.id AS child_id, c.uuid, c.first_name, c.last_name, c.birth_date, c.matricule, c.status, c.current_antenne_id
             FROM child_guardians cg JOIN children c ON c.id = cg.child_id
             WHERE cg.guardian_id = ? AND cg.valid_to IS NULL ORDER BY c.last_name, c.first_name",
            [$g['id']]
        );
        foreach ($rows as &$r) {
            $r['perms'] = $this->permissions((int) $r['link_id']);
        }
        return $rows;
    }

    /** @return array<string,bool> */
    public function permissions(int $linkId): array
    {
        $out = array_fill_keys(array_keys(GuardianService::PORTAL_PERMISSIONS), false);
        foreach ($this->db->all('SELECT permission_code, granted FROM guardian_permissions WHERE child_guardian_id = ? AND valid_to IS NULL', [$linkId]) as $r) {
            $out[$r['permission_code']] = (bool) $r['granted'];
        }
        return $out;
    }

    /**
     * @return array<string,mixed> ligne enfant+lien+droits+responsable
     * @throws HttpException 404 si pas de lien actif, 403 si le droit manque
     */
    public function link(int $userId, string $childUuid, ?string $permission = null): array
    {
        foreach ($this->children($userId) as $c) {
            if (hash_equals((string) $c['uuid'], $childUuid)) {
                if ($permission !== null && empty($c['perms'][$permission])) {
                    throw HttpException::forbidden();
                }
                $c['guardian'] = $this->guardianOf($userId);
                return $c;
            }
        }
        throw HttpException::notFound();
    }
}
