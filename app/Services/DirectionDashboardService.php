<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Indicateurs de direction (cahier des charges §5) sur le périmètre d'antennes de l'acteur. Agrégats uniquement : aucun contenu clinique,
 * aucun nom d'enfant. Les montants ne sont fournis qu'à qui détient `reports.finance`.
 */
final class DirectionDashboardService
{
    private const SPECIALISTS = ['psychologue', 'orthophoniste', 'psychomotricien', 'ergotherapeute', 'kinesitherapeute', 'educateur_specialise'];

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string,mixed> */
    public function indicators(Actor $actor, string $from, string $to): array
    {
        $start = $from . ' 00:00:00';
        $end = $to . ' 23:59:59';
        [$cc, $cp] = $actor->scope->sql('c.current_antenne_id');
        [$sc, $sp] = $actor->scope->sql('s.antenne_id');
        $n = fn (string $sql, array $p): int => (int) $this->db->value($sql, $p);

        $out = [
            'children' => [
                'inscrits' => $n("SELECT COUNT(*) FROM children c WHERE $cc AND c.status = 'INSCRIT'", $cp),
                'suivis' => $n("SELECT COUNT(DISTINCT c.id) FROM children c JOIN child_care_team t ON t.child_id = c.id AND t.valid_to IS NULL WHERE $cc AND c.status = 'INSCRIT'", $cp),
                'nouveaux' => $n("SELECT COUNT(*) FROM children c WHERE $cc AND c.created_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
                'admissions' => $n("SELECT COUNT(*) FROM child_status_history h JOIN children c ON c.id = h.child_id WHERE $cc AND h.to_status = 'INSCRIT' AND h.decided_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
            ],
        ];
        $sessions = ['PLANIFIEE' => 0, 'REALISEE' => 0, 'ANNULEE' => 0];
        foreach ($this->db->all("SELECT s.status, COUNT(*) n FROM therapy_sessions s WHERE $sc AND s.starts_at BETWEEN ? AND ? GROUP BY s.status", array_merge($sp, [$start, $end])) as $r) {
            $sessions[$r['status']] = (int) $r['n'];
        }
        $out['sessions'] = $sessions + ['programmees' => array_sum($sessions) - $sessions['ANNULEE']];
        $out['trend'] = $this->sessionTrend($actor, $to);
        $out['specialties'] = [];
        foreach ($this->db->all("SELECT s.specialty, COUNT(*) n FROM therapy_sessions s WHERE $sc AND s.status = 'REALISEE' AND s.starts_at BETWEEN ? AND ? GROUP BY s.specialty ORDER BY n DESC", array_merge($sp, [$start, $end])) as $r) {
            $out['specialties'][(string) $r['specialty']] = (int) $r['n'];
        }
        $out['records'] = [
            'produits' => $n("SELECT COUNT(*) FROM clinical_records r JOIN children c ON c.id = r.child_id WHERE $cc AND r.kind = 'SEANCE' AND r.deleted_at IS NULL AND r.created_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
            'en_attente' => $n("SELECT COUNT(*) FROM clinical_records r JOIN children c ON c.id = r.child_id WHERE $cc AND r.status = 'SOUMIS' AND r.deleted_at IS NULL", $cp),
            'valides' => $n("SELECT COUNT(*) FROM clinical_records r JOIN children c ON c.id = r.child_id WHERE $cc AND r.status = 'VALIDE' AND r.deleted_at IS NULL AND r.validated_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
            'publies' => $n("SELECT COUNT(*) FROM clinical_records r JOIN children c ON c.id = r.child_id WHERE $cc AND r.visibility = 'PARENT' AND r.deleted_at IS NULL AND r.shared_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
        ];
        $out['parents'] = [
            'reponses' => $n("SELECT COUNT(*) FROM record_replies q JOIN clinical_records r ON r.id = q.record_id JOIN children c ON c.id = r.child_id WHERE $cc AND q.created_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
            'consultes' => $n("SELECT COUNT(*) FROM record_reads d JOIN clinical_records r ON r.id = d.record_id JOIN children c ON c.id = r.child_id WHERE $cc AND d.read_at BETWEEN ? AND ?", array_merge($cp, [$start, $end])),
            'comptes_actifs' => $n("SELECT COUNT(DISTINCT g.id) FROM guardians g JOIN child_guardians cg ON cg.guardian_id = g.id AND cg.valid_to IS NULL JOIN children c ON c.id = cg.child_id WHERE $cc AND g.user_id IS NOT NULL", $cp),
        ];
        [$bc, $bp] = $actor->scope->sql('b.antenne_id');
        $out['boarding'] = [
            'en_cours' => $n("SELECT COUNT(*) FROM boarding_admissions b WHERE $bc AND b.status = 'ACTIVE'", $bp),
            'nuits' => $n("SELECT COUNT(*) FROM boarding_nights b WHERE $bc AND b.status = 'PRESENT' AND b.night_date BETWEEN ? AND ?", array_merge($bp, [$from, $to])),
            'incidents' => $n("SELECT COUNT(*) FROM boarding_entries b WHERE $bc AND b.kind = 'INCIDENT' AND b.entry_date BETWEEN ? AND ?", array_merge($bp, [$from, $to])),
        ];
        [$ic, $ip] = $actor->scope->sql('m.antenne_id');
        [$pc2, $pp2] = $actor->scope->sql('p.antenne_id');
        $out['interventions'] = [
            'missions' => $n("SELECT COUNT(*) FROM school_missions m WHERE $ic AND m.status <> 'ANNULEE' AND m.mission_date BETWEEN ? AND ?", array_merge($ip, [$from, $to])),
            'en_attente' => $n("SELECT COUNT(*) FROM school_mission_reports r JOIN school_missions m ON m.id = r.mission_id WHERE $ic AND r.status = 'SOUMIS'", $ip),
            'en_retard' => $n("SELECT COUNT(*) FROM school_mission_reports r JOIN school_missions m ON m.id = r.mission_id WHERE $ic AND r.status = 'SOUMIS' AND r.submitted_at < ?", array_merge($ip, [gmdate('Y-m-d H:i:s', strtotime('-7 days'))])),
            'valides' => $n("SELECT COUNT(*) FROM school_mission_reports r JOIN school_missions m ON m.id = r.mission_id WHERE $ic AND r.status = 'VALIDE' AND r.reviewed_at BETWEEN ? AND ?", array_merge($ip, [$start, $end])),
            'partenaires' => $n("SELECT COUNT(*) FROM school_partners p WHERE $pc2 AND p.status = 'ACTIF'", $pp2),
        ];
        // Personnel : actif et rattaché au périmètre (ou à toutes les antennes)
        $now = gmdate('Y-m-d H:i:s');
        [$ac, $ap] = $actor->scope->sql('ua.antenne_id');
        $staffBase = "FROM users u WHERE u.user_type = 'STAFF' AND u.status = 'ACTIVE' AND EXISTS (SELECT 1 FROM user_antennes ua WHERE ua.user_id = u.id AND ua.valid_from <= ? AND (ua.valid_to IS NULL OR ua.valid_to > ?) AND (ua.antenne_id IS NULL OR $ac))";
        $spec = implode(',', array_fill(0, count(self::SPECIALISTS), '?'));
        $out['staff'] = [
            'effectif' => $n("SELECT COUNT(*) $staffBase", array_merge([$now, $now], $ap)),
            'specialistes' => $n("SELECT COUNT(*) $staffBase AND EXISTS (SELECT 1 FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id AND ur.valid_to IS NULL AND r.code IN ($spec))", array_merge([$now, $now], $ap, self::SPECIALISTS)),
        ];
        if ($actor->can('reports.finance')) {
            [$fc, $fp] = $actor->scope->sql('i.antenne_id');
            [$pc, $pp] = $actor->scope->sql('p.antenne_id');
            $out['finance'] = [
                'factures' => (int) $this->db->value("SELECT COALESCE(SUM(i.total), 0) FROM invoices i WHERE $fc AND i.kind = 'FACTURE' AND i.status = 'EMISE' AND i.issue_date BETWEEN ? AND ?", array_merge($fp, [$from, $to])),
                'encaisse' => (int) $this->db->value("SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE $pc AND p.status = 'CONFIRME' AND p.received_at BETWEEN ? AND ?", array_merge($pp, [$start, $end])),
                'impayes' => (int) $this->db->value("SELECT COALESCE(SUM(CAST(i.total AS SIGNED) - CAST(i.paid_total AS SIGNED) - CAST(i.credited_total AS SIGNED)), 0) FROM invoices i WHERE $fc AND i.kind = 'FACTURE' AND i.status = 'EMISE' AND i.due_date < ?", array_merge($fp, [gmdate('Y-m-d')])),
            ];
        }
        return $out;
    }

    /**
     * Séances des six derniers mois (jusqu'au mois de la date de fin), par statut. Agrégats uniquement, périmètre d'antennes de l'acteur.
     * @return list<array{month:string,REALISEE:int,PLANIFIEE:int,ANNULEE:int}>
     */
    public function sessionTrend(Actor $actor, string $to): array
    {
        $months = [];
        $anchor = new \DateTimeImmutable(substr($to, 0, 7) . '-01');
        for ($i = 5; $i >= 0; $i--) {
            $months[$anchor->modify("-$i month")->format('Y-m')] = ['month' => $anchor->modify("-$i month")->format('Y-m'), 'REALISEE' => 0, 'PLANIFIEE' => 0, 'ANNULEE' => 0];
        }
        [$sc, $sp] = $actor->scope->sql('s.antenne_id');
        $from = array_key_first($months) . '-01 00:00:00';
        $end = $anchor->modify('last day of this month')->format('Y-m-d') . ' 23:59:59';
        foreach ($this->db->all("SELECT DATE_FORMAT(s.starts_at, '%Y-%m') m, s.status, COUNT(*) n FROM therapy_sessions s WHERE $sc AND s.starts_at BETWEEN ? AND ? GROUP BY m, s.status", array_merge($sp, [$from, $end])) as $r) {
            if (isset($months[$r['m']][$r['status']])) {
                $months[$r['m']][$r['status']] = (int) $r['n'];
            }
        }
        return array_values($months);
    }
}
