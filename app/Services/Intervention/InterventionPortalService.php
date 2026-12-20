<?php
declare(strict_types=1);

namespace App\Services\Intervention;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;

/**
 * Vue parent des interventions scolaires : uniquement les rapports validés ET explicitement partagés, pour les missions
 * qui concernent l'enfant. Extrait limité (déroulement et suites à donner) : les observations ne sortent jamais.
 * Droit `portal.intervention.view` vérifié par PortalAccess.
 */
final class InterventionPortalService
{
    public function __construct(private readonly Database $db, private readonly Crypto $crypto)
    {
    }

    /** @param array<string,mixed> $link @return array<string,mixed> */
    public function view(array $link, int $userId, Request $request): array
    {
        $rows = $this->db->all(
            "SELECT m.title, m.mission_date, p.name AS partner_name, r.content_enc, r.shared_at
             FROM school_mission_children x JOIN school_missions m ON m.id = x.mission_id JOIN school_partners p ON p.id = m.partner_id
             JOIN school_mission_reports r ON r.mission_id = m.id AND r.status = 'VALIDE' AND r.parent_visible = 1
             WHERE x.child_id = ? ORDER BY m.mission_date DESC LIMIT 30",
            [$link['child_id']]
        );
        $out = [];
        foreach ($rows as $r) {
            $c = json_decode($this->crypto->decrypt((string) $r['content_enc'], 'intervention'), true);
            $c = is_array($c) ? $c : [];
            $out[] = ['title' => $r['title'], 'mission_date' => $r['mission_date'], 'partner_name' => $r['partner_name'], 'summary' => (string) ($c['summary'] ?? ''), 'followup' => (string) ($c['followup'] ?? '')];
        }
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $link['child_id'], 'resource' => 'portal.intervention', 'purpose' => null, 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        return ['reports' => $out];
    }
}
