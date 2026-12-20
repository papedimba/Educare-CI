<?php
declare(strict_types=1);

namespace App\Services\Portal;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AuditLogger;
use App\Services\ClinicalService;

/**
 * Suivis partagés : lecture détaillée, confirmation de lecture et réponses du parent (réponse, évolution à domicile, signalement).
 * Chaque responsable ne voit que SES propres réponses (les co-responsables séparés ne se lisent pas entre eux).
 */
final class FollowupReplyService
{
    public const KINDS = ['REPONSE' => 'Répondre au professionnel', 'DOMICILE' => "Partager l'évolution à la maison", 'SIGNALEMENT' => 'Signaler une difficulté ou un changement'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly NotificationService $notifications,
        private readonly AuditLogger $audit,
    ) {
    }

    /** Écrit partagé : PARENT + VALIDE + non médical + de CET enfant, sinon 404. @return array<string,mixed> */
    public function sharedRecord(array $link, string $recordUuid): array
    {
        return $this->db->one(
            "SELECT * FROM clinical_records WHERE uuid = ? AND child_id = ? AND visibility = 'PARENT' AND status = 'VALIDE' AND kind <> 'MEDICAL' AND deleted_at IS NULL",
            [$recordUuid, $link['child_id']]
        ) ?? throw HttpException::notFound();
    }

    /** @return array<string,mixed> contenu affichable (jamais les champs inconnus) + réponses de ce responsable + lecture */
    public function detail(array $link, string $recordUuid): array
    {
        $rec = $this->sharedRecord($link, $recordUuid);
        $c = [];
        try {
            $c = json_decode($this->crypto->decrypt((string) $rec['content_enc'], 'clinical'), true, 512, JSON_THROW_ON_ERROR) ?: [];
        } catch (\Throwable) {
        }
        $fields = [];
        foreach (ClinicalService::SEANCE_FIELDS as $k => $label) {
            if ($rec['kind'] === 'SEANCE' && is_string($c[$k] ?? null) && $c[$k] !== '') {
                $fields[$label] = $c[$k];
            }
        }
        $gid = (int) $link['guardian']['id'];
        $replies = [];
        foreach ($this->db->all('SELECT kind, body_enc, created_at FROM record_replies WHERE record_id = ? AND guardian_id = ? ORDER BY id', [$rec['id'], $gid]) as $q) {
            try {
                $q['body'] = $this->crypto->decrypt((string) $q['body_enc'], 'message');
            } catch (\Throwable) {
                $q['body'] = '(illisible)';
            }
            unset($q['body_enc']);
            $replies[] = $q;
        }
        return [
            'uuid' => $rec['uuid'], 'kind' => $rec['kind'], 'occurred_at' => $rec['occurred_at'],
            'title' => is_string($c['title'] ?? null) ? $c['title'] : '', 'text' => is_string($c['text'] ?? null) ? $c['text'] : '', 'fields' => $fields,
            'replies' => $replies, 'read_at' => $this->db->value('SELECT read_at FROM record_reads WHERE record_id = ? AND guardian_id = ?', [$rec['id'], $gid]),
        ];
    }

    public function confirmRead(array $link, int $userId, string $recordUuid, Request $request): void
    {
        $rec = $this->sharedRecord($link, $recordUuid);
        $n = $this->db->execute('INSERT IGNORE INTO record_reads (record_id, guardian_id, read_at) VALUES (?, ?, ?)', [$rec['id'], $link['guardian']['id'], gmdate('Y-m-d H:i:s')]);
        if ($n === 1) {
            $this->audit->log('portal.read_confirmed', $userId, 'clinical_record', $rec['uuid'], null, null, (int) $link['current_antenne_id'], $request);
        }
    }

    /** @param array<string,mixed> $in */
    public function reply(array $link, int $userId, string $recordUuid, array $in, Request $request): void
    {
        if (empty($link['perms']['portal.followups.reply'])) {
            throw HttpException::forbidden();
        }
        $rec = $this->sharedRecord($link, $recordUuid);
        $kind = (string) ($in['kind'] ?? '');
        $body = trim((string) ($in['body'] ?? ''));
        if (!isset(self::KINDS[$kind])) {
            throw new ValidationException(['kind' => 'Type de message invalide.']);
        }
        if ($body === '' || mb_strlen($body) > 3000) {
            throw new ValidationException(['body' => 'Message de 1 à 3000 caractères.']);
        }
        $uuid = Uuid::v4();
        $this->db->transaction(function () use ($rec, $link, $userId, $kind, $body, $uuid, $request): void {
            $this->db->insert('record_replies', ['uuid' => $uuid, 'record_id' => $rec['id'], 'guardian_id' => $link['guardian']['id'], 'user_id' => $userId, 'kind' => $kind, 'body_enc' => $this->crypto->encrypt($body, 'message'), 'created_at' => gmdate('Y-m-d H:i:s')]);
            $this->audit->log('portal.record_reply', $userId, 'clinical_record', $rec['uuid'], null, ['kind' => $kind], (int) $link['current_antenne_id'], $request);
            // lecture implicite : répondre vaut confirmation de lecture
            $this->db->execute('INSERT IGNORE INTO record_reads (record_id, guardian_id, read_at) VALUES (?, ?, ?)', [$rec['id'], $link['guardian']['id'], gmdate('Y-m-d H:i:s')]);
        });
        $this->notifications->notifyUser((int) $rec['author_id'], $kind === 'SIGNALEMENT' ? 'Signalement d\'un parent' : 'Réponse d\'un parent', 'Un parent a répondu à un de vos comptes rendus.', '/care/children/' . $link['uuid'] . '/records/' . $rec['uuid']);
    }
}
