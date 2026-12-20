<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Database;
use App\Services\Mailer;
use App\Services\WhatsApp\WhatsAppService;

/**
 * Notifications portail + e-mail (file SQL traitée par cron : `php bin/console notifications:send`).
 * Le contenu est volontairement générique : aucune donnée de santé ni nom d'enfant dans un e-mail. Le détail est dans le portail.
 */
final class NotificationService
{
    public const MAX_ATTEMPTS = 5;

    public function __construct(private readonly Database $db, private readonly Mailer $mailer, private readonly string $baseUrl, private readonly ?WhatsAppService $whatsapp = null)
    {
    }

    public function notifyUser(int $userId, string $subject, string $body, ?string $link = null): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $base = ['user_id' => $userId, 'subject' => mb_substr($subject, 0, 160), 'body' => mb_substr($body, 0, 500), 'link' => $link, 'next_attempt_at' => $now, 'created_at' => $now];
        $nid = $this->db->insert('notifications', $base + ['channel' => 'PORTAL', 'status' => 'SENT', 'sent_at' => $now]);
        $this->whatsapp?->enqueue($userId, $nid);
        if ($this->emailEnabled($userId)) {
            $this->db->insert('notifications', $base + ['channel' => 'EMAIL', 'status' => 'PENDING']);
        }
    }

    public function emailEnabled(int $userId): bool
    {
        $v = $this->db->value('SELECT email_enabled FROM notification_preferences WHERE user_id = ?', [$userId]);
        return $v === null || (int) $v === 1;
    }

    public function setEmailEnabled(int $userId, bool $on): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute('INSERT INTO notification_preferences (user_id, email_enabled, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE email_enabled = VALUES(email_enabled), updated_at = VALUES(updated_at)', [$userId, $on ? 1 : 0, $now]);
    }

    /** Personnel actif détenant une permission dans l'antenne (jamais l'exclu : on ne se notifie pas soi-même). @return int nombre de comptes notifiés */
    public function notifyPermissionHolders(string $permission, int $antenneId, string $subject, string $body, ?string $link, int $excludeUserId = 0): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $rows = $this->db->all(
            "SELECT DISTINCT u.id FROM users u
             JOIN user_roles ur ON ur.user_id = u.id AND ur.valid_from <= ? AND (ur.valid_to IS NULL OR ur.valid_to > ?)
             JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id AND p.code = ?
             JOIN user_antennes ua ON ua.user_id = u.id AND ua.valid_from <= ? AND (ua.valid_to IS NULL OR ua.valid_to > ?) AND (ua.antenne_id IS NULL OR ua.antenne_id = ?)
             WHERE u.status = 'ACTIVE' AND u.user_type = 'STAFF' AND u.id <> ?",
            [$now, $now, $permission, $now, $now, $antenneId, $excludeUserId]
        );
        foreach ($rows as $r) {
            $this->notifyUser((int) $r['id'], $subject, $body, $link);
        }
        return count($rows);
    }

    /**
     * Notifie les responsables ayant un lien actif ET le droit « notifications » (et, si précisé, le droit nécessaire à la lecture).
     * @return int nombre de comptes notifiés
     */
    public function notifyGuardiansOfChild(int $childId, string $subject, string $body, ?string $link, ?string $needsPerm = null, ?int $onlyGuardianId = null): int
    {
        $rows = $this->db->all(
            'SELECT cg.id AS link_id, g.user_id FROM child_guardians cg JOIN guardians g ON g.id = cg.guardian_id
             WHERE cg.child_id = ? AND cg.valid_to IS NULL AND g.user_id IS NOT NULL' . ($onlyGuardianId !== null ? ' AND g.id = ?' : ''),
            $onlyGuardianId !== null ? [$childId, $onlyGuardianId] : [$childId]
        );
        $users = [];
        foreach ($rows as $r) {
            $perm = $this->db->all('SELECT permission_code FROM guardian_permissions WHERE child_guardian_id = ? AND granted = 1 AND valid_to IS NULL', [$r['link_id']]);
            $codes = array_column($perm, 'permission_code');
            if (in_array('portal.notifications.receive', $codes, true) && ($needsPerm === null || in_array($needsPerm, $codes, true))) {
                $users[(int) $r['user_id']] = true;
            }
        }
        foreach (array_keys($users) as $uid) {
            $this->notifyUser($uid, $subject, $body, $link);
        }
        return count($users);
    }

    /** @return array{sent:int,failed:int,retry:int} */
    public function processQueue(int $limit = 50): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'retry' => 0];
        $rows = $this->db->all(
            "SELECT n.*, u.email FROM notifications n JOIN users u ON u.id = n.user_id
             WHERE n.channel = 'EMAIL' AND n.status = 'PENDING' AND n.next_attempt_at <= ? ORDER BY n.id LIMIT " . (int) $limit,
            [gmdate('Y-m-d H:i:s')]
        );
        foreach ($rows as $n) {
            $text = $n['body'] . ($n['link'] ? "\n\n" . rtrim($this->baseUrl, '/') . $n['link'] : '') . "\n\nPour votre confidentialité, le détail n'est visible que dans votre espace parent.";
            try {
                $this->mailer->send((string) $n['email'], (string) $n['subject'], $text);
                $this->db->update('notifications', ['status' => 'SENT', 'sent_at' => gmdate('Y-m-d H:i:s'), 'attempts' => (int) $n['attempts'] + 1, 'error' => null], ['id' => $n['id']]);
                $out['sent']++;
            } catch (\Throwable $e) {
                $attempts = (int) $n['attempts'] + 1;
                $final = $attempts >= self::MAX_ATTEMPTS;
                $this->db->update('notifications', [
                    'status' => $final ? 'FAILED' : 'PENDING', 'attempts' => $attempts, 'error' => mb_substr($e->getMessage(), 0, 255),
                    'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 900 * $attempts),
                ], ['id' => $n['id']]);
                $out[$final ? 'failed' : 'retry']++;
            }
        }
        return $out;
    }

    /** @return list<array<string,mixed>> */
    public function inbox(int $userId, int $limit = 30): array
    {
        return $this->db->all("SELECT id, subject, body, link, created_at, read_at FROM notifications WHERE user_id = ? AND channel = 'PORTAL' ORDER BY id DESC LIMIT " . (int) $limit, [$userId]);
    }

    public function unreadCount(int $userId): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL' AND read_at IS NULL", [$userId]);
    }

    public function markAllRead(int $userId): void
    {
        $this->db->execute("UPDATE notifications SET read_at = ? WHERE user_id = ? AND channel = 'PORTAL' AND read_at IS NULL", [gmdate('Y-m-d H:i:s'), $userId]);
    }
}
