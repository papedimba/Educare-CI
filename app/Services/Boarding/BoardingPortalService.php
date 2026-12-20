<?php
declare(strict_types=1);

namespace App\Services\Boarding;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;

/** Vue parent de l'internat : uniquement les entrées explicitement partagées (PARENT) et les présences de nuit. Droit `portal.boarding.view` vérifié par PortalAccess. */
final class BoardingPortalService
{
    public function __construct(private readonly Database $db, private readonly Crypto $crypto)
    {
    }

    /** @param array<string,mixed> $link @return array<string,mixed> */
    public function view(array $link, int $userId, Request $request): array
    {
        $adm = $this->db->one('SELECT id, start_date, end_date, status FROM boarding_admissions WHERE child_id = ? ORDER BY id DESC LIMIT 1', [$link['child_id']]);
        $entries = [];
        $nights = [];
        $reports = [];
        if ($adm !== null) {
            $entries = $this->db->all(
                "SELECT e.entry_date, e.kind, e.content_enc FROM boarding_entries e
                 WHERE e.child_id = ? AND e.visibility = 'PARENT' AND e.kind <> 'SANTE' AND e.entry_date >= ? ORDER BY e.entry_date DESC, e.id DESC LIMIT 100",
                [$link['child_id'], gmdate('Y-m-d', strtotime('-60 days'))]
            );
            foreach ($entries as &$e) {
                $e['text'] = (string) (json_decode($this->crypto->decrypt((string) $e['content_enc'], BoardingService::PURPOSE), true)['text'] ?? '');
                unset($e['content_enc']);
            }
            $nights = $this->db->all('SELECT night_date, status FROM boarding_nights WHERE child_id = ? AND night_date >= ? ORDER BY night_date DESC', [$link['child_id'], gmdate('Y-m-d', strtotime('-30 days'))]);
        }
        // Rapports : uniquement ceux validés par un relecteur ET publiés par un acte motivé.
        foreach ($this->db->all("SELECT period_start, period_end, published_at, content_enc FROM boarding_reports WHERE child_id = ? AND status = 'VALIDE' AND published_at IS NOT NULL ORDER BY period_end DESC LIMIT 24", [$link['child_id']]) as $r) {
            $d = json_decode($this->crypto->decrypt((string) $r['content_enc'], BoardingService::PURPOSE), true);
            $reports[] = ['period_start' => $r['period_start'], 'period_end' => $r['period_end'], 'content' => array_merge(array_fill_keys(array_keys(BoardingReportService::FIELDS), ''), is_array($d) ? $d : [])];
        }
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $link['child_id'], 'resource' => 'portal.boarding', 'purpose' => null, 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        return ['admission' => $adm, 'entries' => $entries, 'nights' => $nights, 'reports' => $reports];
    }
}
