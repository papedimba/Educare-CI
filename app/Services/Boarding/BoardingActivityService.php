<?php
declare(strict_types=1);

namespace App\Services\Boarding;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\AuditLogger;

/** Planning d'activités de l'internat. Aucune donnée d'enfant : titre, horaire, animateur éventuel. */
final class BoardingActivityService
{
    public function __construct(private readonly Database $db, private readonly AccessControl $access, private readonly AuditLogger $audit)
    {
    }

    /** @return list<array<string,mixed>> */
    public function list(Actor $actor, string $from, string $to): array
    {
        [$cond, $p] = $actor->scope->sql('t.antenne_id');
        return $this->db->all(
            "SELECT t.uuid, t.activity_date, t.start_time, t.end_time, t.title, t.description, t.status, a.name AS antenne_name, u.display_name AS leader FROM boarding_activities t
             JOIN antennes a ON a.id = t.antenne_id LEFT JOIN users u ON u.id = t.leader_id WHERE $cond AND t.activity_date BETWEEN ? AND ? ORDER BY t.activity_date, t.start_time LIMIT 500",
            array_merge($p, [$from, $to])
        );
    }

    /** @param array<string,mixed> $in @return string uuid */
    public function create(Actor $actor, array $in, Request $request): string
    {
        if (!$actor->can('boarding.manage')) {
            throw HttpException::forbidden();
        }
        $antenne = $this->db->one('SELECT * FROM antennes WHERE uuid = ? AND is_active = 1', [(string) ($in['antenne'] ?? '')]);
        if ($antenne === null || !$actor->scope->allows((int) $antenne['id'])) {
            throw new ValidationException(['antenne' => 'Antenne invalide ou hors de votre périmètre.']);
        }
        $date = (string) ($in['activity_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false || $d->format('Y-m-d') !== $date || $date < gmdate('Y-m-d', strtotime('-1 day')) || $date > gmdate('Y-m-d', strtotime('+180 days'))) {
            throw new ValidationException(['activity_date' => 'Date invalide (hier à +180 jours).']);
        }
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end) || $end <= $start) {
            throw new ValidationException(['start_time' => 'Horaires invalides : la fin doit suivre le début (HH:MM).']);
        }
        $title = trim((string) ($in['title'] ?? ''));
        $desc = trim((string) ($in['description'] ?? ''));
        if (mb_strlen($title) < 2 || mb_strlen($title) > 150 || mb_strlen($desc) > 500) {
            throw new ValidationException(['title' => 'Titre de 2 à 150 caractères, description de 500 au plus. Aucune donnée d\'enfant ici.']);
        }
        $leader = null;
        if (($in['leader'] ?? '') !== '') {
            $u = $this->db->one("SELECT id FROM users WHERE uuid = ? AND status = 'ACTIVE' AND user_type = 'STAFF'", [(string) $in['leader']]);
            if ($u === null || !$this->access->scopeFor((int) $u['id'])->allows((int) $antenne['id']) || !$this->access->can((int) $u['id'], 'boarding.log')) {
                throw new ValidationException(['leader' => 'Animateur invalide pour cette antenne.']);
            }
            $leader = (int) $u['id'];
        }
        $uuid = Uuid::v4();
        $this->db->insert('boarding_activities', [
            'uuid' => $uuid, 'antenne_id' => $antenne['id'], 'activity_date' => $date, 'start_time' => $start . ':00', 'end_time' => $end . ':00', 'title' => $title,
            'description' => $desc === '' ? null : $desc, 'leader_id' => $leader, 'status' => 'PLANIFIE', 'created_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->audit->log('boarding.activity_planned', $actor->id, 'boarding_activity', $uuid, null, ['date' => $date], (int) $antenne['id'], $request);
        return $uuid;
    }

    public function cancel(Actor $actor, string $uuid, Request $request): void
    {
        if (!$actor->can('boarding.manage')) {
            throw HttpException::forbidden();
        }
        $t = $this->db->one('SELECT * FROM boarding_activities WHERE uuid = ?', [$uuid]);
        if ($t === null || !$actor->scope->allows((int) $t['antenne_id'])) {
            throw HttpException::notFound();
        }
        $this->db->update('boarding_activities', ['status' => 'ANNULE'], ['id' => $t['id']]);
        $this->audit->log('boarding.activity_cancelled', $actor->id, 'boarding_activity', $uuid, null, null, (int) $t['antenne_id'], $request);
    }
}
