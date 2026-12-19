<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;

/** Messagerie parent ↔ établissement : un fil par enfant et par service, corps chiffrés, pas de pièce jointe (différé). */
final class MessagingService
{
    public const PURPOSE = 'message';
    public const SERVICES = ['SECRETARIAT' => 'Secrétariat', 'DIRECTION' => 'Direction', 'PEDAGOGIE' => 'Pédagogie', 'SOIN' => 'Équipe de soin', 'FINANCE' => 'Finance'];
    private const MAX_BODY = 4000;

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly PortalAccess $access,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return list<array<string,mixed>> fils du parent pour un enfant (droit messagerie exigé par l'appelant) */
    public function threadsFor(array $link): array
    {
        return $this->db->all(
            "SELECT t.uuid, t.service, t.subject, t.status, t.last_message_at,
                    (SELECT COUNT(*) FROM messages m WHERE m.thread_id = t.id AND m.sender = 'STAFF' AND m.read_at IS NULL) AS unread
             FROM message_threads t WHERE t.child_id = ? AND t.guardian_id = ? ORDER BY t.last_message_at DESC LIMIT 50",
            [$link['child_id'], $link['guardian']['id']]
        );
    }

    /** @param array<string,mixed> $link @param array<string,mixed> $in @return string uuid du fil */
    public function open(array $link, int $userId, array $in, Request $request): string
    {
        $service = (string) ($in['service'] ?? '');
        $subject = trim((string) ($in['subject'] ?? ''));
        $body = $this->body($in);
        $errors = [];
        if (!isset(self::SERVICES[$service])) {
            $errors['service'] = 'Service invalide.';
        }
        if (mb_strlen($subject) < 3 || mb_strlen($subject) > 160) {
            $errors['subject'] = 'Objet de 3 à 160 caractères.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return $this->db->transaction(function () use ($link, $userId, $service, $subject, $body, $request): string {
            $now = gmdate('Y-m-d H:i:s');
            $uuid = Uuid::v4();
            $tid = $this->db->insert('message_threads', [
                'uuid' => $uuid, 'child_id' => $link['child_id'], 'guardian_id' => $link['guardian']['id'], 'service' => $service,
                'subject' => $subject, 'status' => 'OPEN', 'last_message_at' => $now, 'created_at' => $now,
            ]);
            $this->db->insert('messages', ['thread_id' => $tid, 'sender' => 'GUARDIAN', 'sender_user_id' => $userId, 'body_enc' => $this->crypto->encrypt($body, self::PURPOSE), 'created_at' => $now]);
            $this->audit->log('portal.thread_opened', $userId, 'message_thread', $uuid, null, ['service' => $service], (int) $link['current_antenne_id'], $request);
            return $uuid;
        });
    }

    /** Fil du parent : doit appartenir à CE responsable ET à un enfant encore lié avec droit messagerie. @return array<string,mixed> */
    public function threadForGuardian(int $userId, string $threadUuid): array
    {
        $t = $this->db->one('SELECT t.*, c.uuid AS child_uuid FROM message_threads t JOIN children c ON c.id = t.child_id WHERE t.uuid = ?', [$threadUuid]);
        $g = $this->access->guardianOf($userId);
        if ($t === null || $g === null || (int) $t['guardian_id'] !== (int) $g['id']) {
            throw HttpException::notFound();
        }
        $t['link'] = $this->access->link($userId, (string) $t['child_uuid'], 'portal.messages.use');
        return $t;
    }

    /** @return list<array<string,mixed>> messages déchiffrés ; marque lus ceux du personnel si $markReadFor = 'GUARDIAN' */
    public function messages(array $thread, string $reader): array
    {
        $rows = $this->db->all('SELECT id, sender, sender_user_id, body_enc, created_at, read_at FROM messages WHERE thread_id = ? ORDER BY id', [$thread['id']]);
        $other = $reader === 'GUARDIAN' ? 'STAFF' : 'GUARDIAN';
        foreach ($rows as &$m) {
            try {
                $m['body'] = $this->crypto->decrypt((string) $m['body_enc'], self::PURPOSE);
            } catch (\Throwable) {
                $m['body'] = '(message illisible)';
            }
            unset($m['body_enc']);
        }
        $this->db->execute('UPDATE messages SET read_at = ? WHERE thread_id = ? AND sender = ? AND read_at IS NULL', [gmdate('Y-m-d H:i:s'), $thread['id'], $other]);
        return $rows;
    }

    public function reply(array $thread, int $userId, string $body, Request $request): void
    {
        if ($thread['status'] !== 'OPEN') {
            throw new ValidationException(['body' => 'Ce fil est clos.']);
        }
        $body = $this->body(['body' => $body]);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($thread, $userId, $body, $now): void {
            $this->db->insert('messages', ['thread_id' => $thread['id'], 'sender' => 'GUARDIAN', 'sender_user_id' => $userId, 'body_enc' => $this->crypto->encrypt($body, self::PURPOSE), 'created_at' => $now]);
            $this->db->update('message_threads', ['last_message_at' => $now], ['id' => $thread['id']]);
        });
    }

    // ---- côté établissement (périmètre antenne de l'enfant) ----

    /** @return list<array<string,mixed>> */
    public function inbox(Actor $actor, bool $onlyOpen = true): array
    {
        [$cond, $p] = $actor->scope->sql('c.current_antenne_id');
        return $this->db->all(
            "SELECT t.uuid, t.service, t.subject, t.status, t.last_message_at, c.uuid AS child_uuid, c.first_name, c.last_name, c.matricule,
                    g.first_name AS g_first, g.last_name AS g_last,
                    (SELECT COUNT(*) FROM messages m WHERE m.thread_id = t.id AND m.sender = 'GUARDIAN' AND m.read_at IS NULL) AS unread
             FROM message_threads t JOIN children c ON c.id = t.child_id JOIN guardians g ON g.id = t.guardian_id
             WHERE $cond" . ($onlyOpen ? " AND t.status = 'OPEN'" : '') . ' ORDER BY t.last_message_at DESC LIMIT 100',
            $p
        );
    }

    /** @return array<string,mixed> */
    public function threadForStaff(Actor $actor, string $threadUuid): array
    {
        $t = $this->db->one(
            'SELECT t.*, c.uuid AS child_uuid, c.first_name, c.last_name, c.matricule, c.current_antenne_id, g.first_name AS g_first, g.last_name AS g_last, g.user_id AS g_user
             FROM message_threads t JOIN children c ON c.id = t.child_id JOIN guardians g ON g.id = t.guardian_id WHERE t.uuid = ?',
            [$threadUuid]
        );
        if ($t === null || !$actor->scope->allows((int) $t['current_antenne_id'])) {
            throw HttpException::notFound();
        }
        return $t;
    }

    public function staffReply(Actor $actor, array $thread, string $body, Request $request): void
    {
        $body = $this->body(['body' => $body]);
        if ($thread['status'] !== 'OPEN') {
            throw new ValidationException(['body' => 'Ce fil est clos.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($actor, $thread, $body, $now, $request): void {
            $this->db->insert('messages', ['thread_id' => $thread['id'], 'sender' => 'STAFF', 'sender_user_id' => $actor->id, 'body_enc' => $this->crypto->encrypt($body, self::PURPOSE), 'created_at' => $now]);
            $this->db->update('message_threads', ['last_message_at' => $now], ['id' => $thread['id']]);
            $this->audit->log('portal.thread_replied', $actor->id, 'message_thread', $thread['uuid'], null, null, (int) $thread['current_antenne_id'], $request);
        });
        $this->notifications->notifyGuardiansOfChild((int) $thread['child_id'], 'Nouveau message de l\'établissement', 'Vous avez un nouveau message dans votre espace parent.', '/portal/children/' . $thread['child_uuid'] . '/messages/' . $thread['uuid'], 'portal.messages.use', (int) $thread['guardian_id']);
    }

    public function close(Actor $actor, array $thread, Request $request): void
    {
        $this->db->update('message_threads', ['status' => 'CLOSED'], ['id' => $thread['id']]);
        $this->audit->log('portal.thread_closed', $actor->id, 'message_thread', $thread['uuid'], null, null, (int) $thread['current_antenne_id'], $request);
    }

    /** @param array<string,mixed> $in */
    private function body(array $in): string
    {
        $b = trim((string) ($in['body'] ?? ''));
        if ($b === '' || mb_strlen($b) > self::MAX_BODY) {
            throw new ValidationException(['body' => 'Message de 1 à ' . self::MAX_BODY . ' caractères.']);
        }
        return $b;
    }
}
