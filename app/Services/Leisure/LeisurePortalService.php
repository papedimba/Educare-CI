<?php
declare(strict_types=1);

namespace App\Services\Leisure;

use App\Core\Database;
use App\Core\Request;

/** Vue parent des loisirs : seulement les événements auxquels l'enfant est inscrit. Droit `portal.leisure.view` vérifié par PortalAccess. */
final class LeisurePortalService
{
    public function __construct(private readonly Database $db, private readonly LeisureService $leisure)
    {
    }

    /** @param array<string,mixed> $link @return array<string,mixed> */
    public function view(array $link, int $userId, Request $request): array
    {
        $rows = $this->db->all(
            "SELECT r.uuid AS registration_uuid, r.invoice_id, e.title, e.kind, e.event_date, e.start_time, e.end_time, e.location, e.description, e.status AS event_status, e.needs_authorization, e.fee,
                    r.authorization_status, a.status AS attendance
             FROM leisure_registrations r JOIN leisure_events e ON e.id = r.event_id LEFT JOIN leisure_attendance a ON a.registration_id = r.id
             WHERE r.child_id = ? AND r.status = 'INSCRIT' AND e.event_date >= ? ORDER BY e.event_date, e.start_time LIMIT 50",
            [$link['child_id'], gmdate('Y-m-d', strtotime('-90 days'))]
        );
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $link['child_id'], 'resource' => 'portal.leisure', 'purpose' => null, 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        return ['events' => $rows, 'open' => !empty($link['perms']['portal.leisure.register']) ? $this->leisure->openForChild((int) $link['child_id'], (int) $link['current_antenne_id']) : [], 'canRegister' => !empty($link['perms']['portal.leisure.register']), 'authLabels' => LeisureService::AUTH, 'attLabels' => LeisureService::ATTENDANCE];
    }
}
