<?php
declare(strict_types=1);

namespace App\Services\Support;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;

/** Vue parent du soutien scolaire : ateliers de l'enfant, présences, objectifs explicitement partagés. Droit `portal.support.view` vérifié par PortalAccess. */
final class SupportPortalService
{
    public function __construct(private readonly Database $db, private readonly Crypto $crypto)
    {
    }

    /** @param array<string,mixed> $link @return array<string,mixed> */
    public function view(array $link, int $userId, Request $request): array
    {
        $groups = $this->db->all(
            "SELECT g.id, g.name, g.subject, m.status, m.start_date, m.end_date FROM support_members m JOIN support_groups g ON g.id = m.group_id WHERE m.child_id = ? ORDER BY m.status, g.name LIMIT 20",
            [$link['child_id']]
        );
        foreach ($groups as &$g) {
            $g['attendance'] = $this->db->all(
                "SELECT s.session_date, a.status FROM support_attendance a JOIN support_sessions s ON s.id = a.session_id WHERE a.child_id = ? AND s.group_id = ? AND s.session_date >= ? ORDER BY s.session_date DESC LIMIT 30",
                [$link['child_id'], $g['id'], gmdate('Y-m-d', strtotime('-90 days'))]
            );
            $g['objectives'] = [];
            foreach ($this->db->all('SELECT text_enc, status FROM support_objectives WHERE child_id = ? AND group_id = ? AND parent_visible = 1 ORDER BY id', [$link['child_id'], $g['id']]) as $o) {
                $g['objectives'][] = ['text' => $this->crypto->decrypt((string) $o['text_enc'], 'support'), 'status' => $o['status']];
            }
            unset($g['id']);
        }
        unset($g);
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $link['child_id'], 'resource' => 'portal.support', 'purpose' => null, 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        return ['groups' => $groups];
    }
}
