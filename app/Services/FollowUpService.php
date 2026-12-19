<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;

/** Frise chronologique d'un enfant et liste des échéances de suivi. Lecture seule, dans les limites de ClinicalAccess. */
final class FollowUpService
{
    public const PPA_WARN_DAYS = 30;
    public const BILAN_MAX_DAYS = 180;

    public function __construct(
        private readonly Database $db,
        private readonly ClinicalAccess $access,
        private readonly ClinicalService $clinical,
        private readonly PpaService $ppa,
        private readonly CareTeamService $team,
    ) {
    }

    /**
     * @param array{child:array<string,mixed>,mode:string} $ctx
     * @return list<array{at:string,type:string,label:string,detail:string,link:?string}> du plus récent au plus ancien
     */
    public function timeline(Actor $actor, array $ctx, ?Request $request = null): array
    {
        $child = $ctx['child'];
        $base = '/care/children/' . $child['uuid'];
        $events = [];
        foreach ($this->clinical->list($actor, $ctx, $request) as $r) { // déjà filtré (visibilité, brouillons, types lisibles)
            if ($r['kind'] === 'MEDICAL') {
                continue; // le médical n'entre jamais dans la frise : accès sur motif uniquement
            }
            $events[] = [
                'at' => (string) $r['occurred_at'], 'type' => (string) $r['kind'], 'label' => ClinicalAccess::KIND_LABELS[$r['kind']] ?? (string) $r['kind'],
                'detail' => (string) $r['title'] . ($r['status'] === 'BROUILLON' ? ' (brouillon)' : ''), 'link' => $base . '/records/' . $r['uuid'],
            ];
        }
        if (in_array($ctx['mode'], [ClinicalAccess::MODE_TEAM, ClinicalAccess::MODE_SUPERVISE], true)) {
            foreach ($this->ppa->versions($child) as $p) {
                if ($p['status'] === 'BROUILLON') {
                    continue;
                }
                $events[] = [
                    'at' => (string) ($p['validated_at'] ?? $p['created_at']), 'type' => 'PPA', 'label' => 'PPA v' . $p['version'],
                    'detail' => ($p['status'] === 'ACTIF' ? 'Actif' : 'Archivé') . ', revue prévue le ' . $p['review_date'], 'link' => $base . '/ppa',
                ];
            }
            $rows = $this->db->all(
                "SELECT s.starts_at, s.specialty, s.kind, u.display_name, p.attendance FROM therapy_sessions s
                 JOIN session_participants p ON p.session_id = s.id JOIN users u ON u.id = s.therapist_id
                 WHERE p.child_id = ? AND s.status = 'REALISEE' ORDER BY s.starts_at DESC LIMIT 200",
                [$child['id']]
            );
            foreach ($rows as $s) {
                $events[] = [
                    'at' => (string) $s['starts_at'], 'type' => 'SESSION', 'label' => 'Séance ' . (TherapyService::SPECIALTIES[$s['specialty']] ?? $s['specialty']),
                    'detail' => $s['display_name'] . ' — ' . ($s['attendance'] ?? 'présence non renseignée'), 'link' => null,
                ];
            }
        }
        usort($events, static fn (array $a, array $b): int => strcmp($b['at'], $a['at']));
        return $events;
    }

    /**
     * Enfants à suivre : PPA à réviser (≤ 30 jours) ou absent, dernier bilan validé de plus de 180 jours ou absent.
     * @return list<array<string,mixed>> triés par urgence
     */
    public function due(Actor $actor): array
    {
        $children = [];
        if ($actor->can('clinical.view')) {
            foreach ($this->team->childrenOf($actor) as $c) {
                $children[$c['uuid']] = $c + ['mode' => ClinicalAccess::MODE_TEAM];
            }
        }
        if ($actor->can('clinical.supervise')) {
            [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
            foreach ($this->db->all("SELECT c.uuid, c.matricule, c.last_name, c.first_name FROM children c WHERE c.status IN ('ADMIS','INSCRIT') AND $cond ORDER BY c.last_name LIMIT 300", $p) as $c) {
                $children[$c['uuid']] ??= $c + ['mode' => ClinicalAccess::MODE_SUPERVISE];
            }
        }
        if ($children === []) {
            return [];
        }
        $byUuid = $this->db->all('SELECT id, uuid FROM children WHERE uuid IN (' . implode(',', array_fill(0, count($children), '?')) . ')', array_keys($children));
        $idOf = [];
        foreach ($byUuid as $r) {
            $idOf[$r['uuid']] = (int) $r['id'];
        }
        $in = implode(',', array_fill(0, count($idOf), '?'));
        $ppa = [];
        foreach ($this->db->all("SELECT child_id, review_date FROM ppa WHERE status = 'ACTIF' AND child_id IN ($in)", array_values($idOf)) as $r) {
            $ppa[(int) $r['child_id']] = $r['review_date'];
        }
        $bilan = [];
        foreach ($this->db->all("SELECT child_id, MAX(occurred_at) AS last_at FROM clinical_records WHERE kind = 'BILAN' AND status = 'VALIDE' AND deleted_at IS NULL AND child_id IN ($in) GROUP BY child_id", array_values($idOf)) as $r) {
            $bilan[(int) $r['child_id']] = $r['last_at'];
        }
        $today = gmdate('Y-m-d');
        $limit = gmdate('Y-m-d', strtotime('+' . self::PPA_WARN_DAYS . ' days'));
        $bilanLimit = gmdate('Y-m-d H:i:s', strtotime('-' . self::BILAN_MAX_DAYS . ' days'));
        $out = [];
        foreach ($children as $uuid => $c) {
            $id = $idOf[$uuid] ?? 0;
            $flags = [];
            $urgency = 9;
            if (!isset($ppa[$id])) {
                $flags[] = 'Aucun PPA actif';
                $urgency = 0;
            } elseif ($ppa[$id] < $today) {
                $flags[] = 'Revue du PPA en retard (' . $ppa[$id] . ')';
                $urgency = 1;
            } elseif ($ppa[$id] <= $limit) {
                $flags[] = 'Revue du PPA le ' . $ppa[$id];
                $urgency = min($urgency, 2);
            }
            $mayReadBilan = in_array('BILAN', $this->access->readableKinds($actor, $c['mode']), true);
            if ($mayReadBilan) {
                if (!isset($bilan[$id])) {
                    $flags[] = 'Aucun bilan validé';
                    $urgency = min($urgency, 3);
                } elseif ($bilan[$id] < $bilanLimit) {
                    $flags[] = 'Dernier bilan du ' . substr($bilan[$id], 0, 10) . ' (plus de ' . self::BILAN_MAX_DAYS . ' jours)';
                    $urgency = min($urgency, 3);
                }
            }
            if ($flags !== []) {
                $out[] = ['uuid' => $uuid, 'matricule' => $c['matricule'], 'name' => $c['last_name'] . ' ' . $c['first_name'], 'flags' => $flags, 'urgency' => $urgency];
            }
        }
        usort($out, static fn (array $a, array $b): int => [$a['urgency'], $a['name']] <=> [$b['urgency'], $b['name']]);
        return $out;
    }
}
