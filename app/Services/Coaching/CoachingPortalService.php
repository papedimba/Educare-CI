<?php
declare(strict_types=1);

namespace App\Services\Coaching;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;

/**
 * Vue parent du coaching : notes explicitement partagées pour l'enfant, formations parentales du responsable connecté.
 * Droits `portal.coaching.view` / `portal.coaching.register` vérifiés par PortalAccess (la page exige au moins l'un des deux).
 */
final class CoachingPortalService
{
    public function __construct(private readonly Database $db, private readonly Crypto $crypto, private readonly CoachingWorkshopService $workshops)
    {
    }

    /** @param array<string,mixed> $link @return array<string,mixed> */
    public function view(array $link, int $userId, Request $request): array
    {
        $notes = [];
        if (!empty($link['perms']['portal.coaching.view'])) {
            foreach ($this->db->all(
                "SELECT n.note_date, n.kind, n.content_enc FROM coaching_notes n JOIN coaching_cases k ON k.id = n.case_id WHERE k.child_id = ? AND n.parent_visible = 1 ORDER BY n.note_date DESC, n.id DESC LIMIT 30",
                [$link['child_id']]
            ) as $r) {
                $notes[] = ['note_date' => $r['note_date'], 'kind' => $r['kind'], 'content' => $this->crypto->decrypt((string) $r['content_enc'], 'coaching')];
            }
        }
        $canRegister = !empty($link['perms']['portal.coaching.register']);
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $link['child_id'], 'resource' => 'portal.coaching', 'purpose' => null, 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        return [
            'notes' => $notes, 'canView' => !empty($link['perms']['portal.coaching.view']), 'canRegister' => $canRegister,
            'mine' => $canRegister ? $this->workshops->mine((int) $link['guardian']['id']) : [],
            'open' => $canRegister ? $this->workshops->openFor((int) $link['current_antenne_id'], (int) $link['guardian']['id']) : [],
        ];
    }
}
