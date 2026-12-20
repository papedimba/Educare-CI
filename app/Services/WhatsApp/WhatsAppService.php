<?php
declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Env;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;

/**
 * Canal WhatsApp des notifications du portail parents. Garanties :
 * - consentement explicite du responsable, prouvé par un code reçu sur le numéro ; retrait à tout moment (portail, STOP, personnel) ;
 * - gabarit générique unique : aucune donnée d'enfant, de santé ni lien dans le message ;
 * - « remis » / « lu » uniquement sur confirmation signée du prestataire (webhook) ; « envoyé » = accepté par le prestataire, rien de plus ;
 * - aucun envoi tant que la configuration (jetons dans `.env`) est incomplète.
 */
final class WhatsAppService
{
    public const MAX_ATTEMPTS = 5;
    public const DAILY_CAP = 5;
    public const CODE_TTL = 600;
    public const CODE_MAX_ATTEMPTS = 5;
    public const CODE_MAX_PER_HOUR = 3;
    public const STATUSES = ['QUEUED' => 'En attente', 'SENT' => 'Acceptée par WhatsApp', 'DELIVERED' => 'Remise (confirmée)', 'READ' => 'Lue (confirmée)', 'FAILED' => 'Échec'];
    private const RANK = ['QUEUED' => 0, 'SENT' => 1, 'DELIVERED' => 2, 'READ' => 3];
    private const STOP_WORDS = ['STOP', 'ARRET', 'ARRETER', 'DESABONNER', 'DESABONNEMENT', 'UNSUBSCRIBE'];

    public function __construct(
        private readonly Database $db,
        private readonly Crypto $crypto,
        private readonly WhatsAppTransport $transport,
        private readonly AuditLogger $audit,
    ) {
    }

    // ---------- configuration ----------

    public static function enabled(): bool
    {
        return Env::bool('WHATSAPP_ENABLED') && (string) Env::get('WHATSAPP_PHONE_NUMBER_ID', '') !== '' && (string) Env::get('WHATSAPP_ACCESS_TOKEN', '') !== '';
    }

    public static function webhookConfigured(): bool
    {
        return (string) Env::get('WHATSAPP_APP_SECRET', '') !== '' && (string) Env::get('WHATSAPP_VERIFY_TOKEN', '') !== '';
    }

    private static function lang(): string
    {
        return (string) Env::get('WHATSAPP_LANG', 'fr');
    }

    /** Numéro international saisi (+225…, 00225…) → chiffres seuls, ou null. */
    public static function normalizePhone(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '' || !preg_match('/^(\+|00)[0-9 .\-()]{7,24}$/', $raw)) {
            return null;
        }
        $d = (string) preg_replace('/\D/', '', $raw);
        if (str_starts_with($raw, '00')) {
            $d = substr($d, 2);
        }
        return preg_match('/^[1-9][0-9]{7,14}$/', $d) ? $d : null;
    }

    private static function phoneHash(string $digits): string
    {
        return hash_hmac('sha256', 'wa-phone|' . $digits, (string) Env::get('APP_KEY', 'educare'));
    }

    private static function codeHash(string $code, string $consentUuid): string
    {
        return hash_hmac('sha256', 'wa-code|' . $consentUuid . '|' . $code, (string) Env::get('APP_KEY', 'educare'));
    }

    private static function mask(string $digits): string
    {
        return '+' . substr($digits, 0, 3) . str_repeat('•', max(0, strlen($digits) - 5)) . substr($digits, -2);
    }

    // ---------- consentement (portail) ----------

    /** @return array<string,mixed>|null consentement en cours (PENDING/ACTIVE) du responsable, numéro masqué */
    public function consentOf(int $guardianId): ?array
    {
        $c = $this->db->one("SELECT uuid, status, phone_enc, activated_at, code_expires_at FROM whatsapp_consents WHERE guardian_id = ? AND active_key = 1", [$guardianId]);
        if ($c === null) {
            return null;
        }
        $c['phone_masked'] = self::mask($this->crypto->decrypt((string) $c['phone_enc'], 'whatsapp'));
        unset($c['phone_enc']);
        return $c;
    }

    /** Demande d'inscription : envoie un code de vérification sur le numéro (aucun message d'information avant la preuve). */
    public function requestOptIn(array $guardian, int $userId, string $rawPhone, Request $request): void
    {
        if (!self::enabled()) {
            throw new ValidationException(['whatsapp' => 'Le service WhatsApp n\'est pas disponible pour le moment.']);
        }
        $digits = self::normalizePhone($rawPhone);
        if ($digits === null) {
            throw new ValidationException(['phone' => 'Numéro international requis, par exemple +225 01 02 03 04 05.']);
        }
        $existing = $this->db->one('SELECT id, status FROM whatsapp_consents WHERE guardian_id = ? AND active_key = 1', [$guardian['id']]);
        if ($existing !== null && $existing['status'] === 'ACTIVE') {
            throw new ValidationException(['whatsapp' => 'WhatsApp est déjà activé : désactivez-le avant de changer de numéro.']);
        }
        $recent = (int) $this->db->value("SELECT COUNT(*) FROM whatsapp_messages m JOIN whatsapp_consents c ON c.id = m.consent_id WHERE c.guardian_id = ? AND m.kind = 'CODE' AND m.created_at >= ?", [$guardian['id'], gmdate('Y-m-d H:i:s', time() - 3600)]);
        if ($recent >= self::CODE_MAX_PER_HOUR) {
            throw new ValidationException(['whatsapp' => 'Trop de codes demandés : réessayez dans une heure.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $uuid = Uuid::v4();
        $cid = $this->db->transaction(function () use ($existing, $guardian, $userId, $digits, $uuid, $code, $now): int {
            if ($existing !== null) {
                $this->db->update('whatsapp_consents', ['status' => 'REVOKED', 'active_key' => null, 'code_hash' => null, 'revoked_at' => $now, 'revoked_reason' => 'PARENT', 'updated_at' => $now], ['id' => $existing['id']]);
            }
            return $this->db->insert('whatsapp_consents', ['uuid' => $uuid, 'guardian_id' => $guardian['id'], 'user_id' => $userId, 'phone_enc' => $this->crypto->encrypt($digits, 'whatsapp'), 'phone_hash' => self::phoneHash($digits), 'status' => 'PENDING', 'active_key' => 1, 'code_hash' => self::codeHash($code, $uuid), 'code_expires_at' => gmdate('Y-m-d H:i:s', time() + self::CODE_TTL), 'created_at' => $now, 'updated_at' => $now]);
        });
        $mid = $this->db->insert('whatsapp_messages', ['uuid' => Uuid::v4(), 'consent_id' => $cid, 'notification_id' => null, 'kind' => 'CODE', 'status' => 'QUEUED', 'next_attempt_at' => $now, 'created_at' => $now]);
        try {
            $pid = $this->transport->sendTemplate($digits, (string) Env::get('WHATSAPP_TEMPLATE_CODE', 'educare_code'), self::lang(), [$code], true);
            $this->db->update('whatsapp_messages', ['status' => 'SENT', 'provider_message_id' => $pid, 'sent_at' => gmdate('Y-m-d H:i:s'), 'attempts' => 1], ['id' => $mid]);
        } catch (WhatsAppException $e) {
            $this->db->update('whatsapp_messages', ['status' => 'FAILED', 'attempts' => 1, 'error' => mb_substr($e->getMessage(), 0, 120)], ['id' => $mid]);
            $this->db->update('whatsapp_consents', ['status' => 'REVOKED', 'active_key' => null, 'code_hash' => null, 'revoked_at' => gmdate('Y-m-d H:i:s'), 'revoked_reason' => 'EXPIRE', 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $cid]);
            throw new ValidationException(['whatsapp' => 'Impossible d\'envoyer le code pour le moment. Vérifiez le numéro ou réessayez plus tard.']);
        }
        $this->audit->log('whatsapp.optin_requested', $userId, 'whatsapp_consent', $uuid, null, null, null, $request);
    }

    public function confirm(array $guardian, int $userId, string $code, Request $request): void
    {
        $c = $this->db->one("SELECT * FROM whatsapp_consents WHERE guardian_id = ? AND active_key = 1 AND status = 'PENDING'", [$guardian['id']]);
        if ($c === null) {
            throw new ValidationException(['code' => 'Aucune demande en cours : demandez un nouveau code.']);
        }
        $now = gmdate('Y-m-d H:i:s');
        if ($c['code_expires_at'] < $now || (int) $c['code_attempts'] >= self::CODE_MAX_ATTEMPTS) {
            $this->revoke($c, 'EXPIRE', $userId, $request);
            throw new ValidationException(['code' => 'Code expiré ou trop d\'essais : demandez un nouveau code.']);
        }
        if (!preg_match('/^[0-9]{6}$/', trim($code)) || !hash_equals((string) $c['code_hash'], self::codeHash(trim($code), (string) $c['uuid']))) {
            $this->db->execute('UPDATE whatsapp_consents SET code_attempts = code_attempts + 1, updated_at = ? WHERE id = ?', [$now, $c['id']]);
            throw new ValidationException(['code' => 'Code incorrect.']);
        }
        $this->db->update('whatsapp_consents', ['status' => 'ACTIVE', 'code_hash' => null, 'code_expires_at' => null, 'activated_at' => $now, 'updated_at' => $now], ['id' => $c['id']]);
        $this->audit->log('whatsapp.optin_confirmed', $userId, 'whatsapp_consent', $c['uuid'], null, null, null, $request);
    }

    /** Retrait par le responsable. */
    public function stop(array $guardian, int $userId, Request $request): void
    {
        $c = $this->db->one('SELECT * FROM whatsapp_consents WHERE guardian_id = ? AND active_key = 1', [$guardian['id']]);
        if ($c === null) {
            throw new ValidationException(['whatsapp' => 'WhatsApp n\'est pas activé.']);
        }
        $this->revoke($c, 'PARENT', $userId, $request);
    }

    /** @param array<string,mixed> $c */
    private function revoke(array $c, string $reason, ?int $userId, ?Request $request): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->update('whatsapp_consents', ['status' => 'REVOKED', 'active_key' => null, 'code_hash' => null, 'revoked_at' => $now, 'revoked_reason' => $reason, 'updated_at' => $now], ['id' => $c['id']]);
        $this->db->execute("UPDATE whatsapp_messages SET status = 'FAILED', error = 'consentement retiré' WHERE consent_id = ? AND status = 'QUEUED'", [$c['id']]);
        $this->audit->log('whatsapp.revoked_' . strtolower($reason), $userId, 'whatsapp_consent', $c['uuid'], null, null, null, $request);
    }

    public function revokeByStaff(Actor $actor, string $consentUuid, Request $request): void
    {
        if (!$actor->can('whatsapp.manage')) {
            throw HttpException::forbidden();
        }
        $c = $this->db->one('SELECT * FROM whatsapp_consents WHERE uuid = ? AND active_key = 1', [$consentUuid]);
        if ($c === null) {
            throw HttpException::notFound();
        }
        $this->revoke($c, 'STAFF', $actor->id, $request);
    }

    // ---------- file d'envoi ----------

    /** Appelé à chaque notification du portail : met un message générique en file si le responsable a un consentement actif. */
    public function enqueue(int $userId, int $notificationId): void
    {
        if (!self::enabled()) {
            return;
        }
        $c = $this->db->one("SELECT id FROM whatsapp_consents WHERE user_id = ? AND active_key = 1 AND status = 'ACTIVE'", [$userId]);
        if ($c === null) {
            return;
        }
        $today = (int) $this->db->value("SELECT COUNT(*) FROM whatsapp_messages WHERE consent_id = ? AND kind = 'NOTIFICATION' AND created_at >= ?", [$c['id'], gmdate('Y-m-d H:i:s', time() - 86400)]);
        if ($today >= self::DAILY_CAP) {
            return; // plafond quotidien : la notification reste dans le portail
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('whatsapp_messages', ['uuid' => Uuid::v4(), 'consent_id' => $c['id'], 'notification_id' => $notificationId, 'kind' => 'NOTIFICATION', 'status' => 'QUEUED', 'next_attempt_at' => $now, 'created_at' => $now]);
    }

    /** @return array{sent:int,failed:int,retry:int} */
    public function processQueue(int $limit = 50): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'retry' => 0];
        if (!self::enabled()) {
            return $out;
        }
        $rows = $this->db->all(
            "SELECT m.id, m.attempts, c.status AS consent_status, c.phone_enc FROM whatsapp_messages m JOIN whatsapp_consents c ON c.id = m.consent_id
             WHERE m.kind = 'NOTIFICATION' AND m.status = 'QUEUED' AND m.next_attempt_at <= ? ORDER BY m.id LIMIT " . (int) $limit,
            [gmdate('Y-m-d H:i:s')]
        );
        foreach ($rows as $m) {
            if ($m['consent_status'] !== 'ACTIVE') {
                $this->db->update('whatsapp_messages', ['status' => 'FAILED', 'error' => 'consentement retiré'], ['id' => $m['id']]);
                $out['failed']++;
                continue;
            }
            try {
                $pid = $this->transport->sendTemplate($this->crypto->decrypt((string) $m['phone_enc'], 'whatsapp'), (string) Env::get('WHATSAPP_TEMPLATE_NOTIFICATION', 'educare_notification'), self::lang());
                $this->db->update('whatsapp_messages', ['status' => 'SENT', 'provider_message_id' => $pid, 'sent_at' => gmdate('Y-m-d H:i:s'), 'attempts' => (int) $m['attempts'] + 1, 'error' => null], ['id' => $m['id']]);
                $out['sent']++;
            } catch (WhatsAppException $e) {
                $attempts = (int) $m['attempts'] + 1;
                $final = $e->permanent || $attempts >= self::MAX_ATTEMPTS;
                $this->db->update('whatsapp_messages', ['status' => $final ? 'FAILED' : 'QUEUED', 'attempts' => $attempts, 'error' => mb_substr($e->getMessage(), 0, 120), 'next_attempt_at' => gmdate('Y-m-d H:i:s', time() + 900 * $attempts)], ['id' => $m['id']]);
                $out[$final ? 'failed' : 'retry']++;
            }
        }
        return $out;
    }

    // ---------- webhook du prestataire ----------

    public static function verifyChallenge(string $mode, string $token, string $challenge): ?string
    {
        $expected = (string) Env::get('WHATSAPP_VERIFY_TOKEN', '');
        return self::webhookConfigured() && $mode === 'subscribe' && hash_equals($expected, $token) && preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $challenge) ? $challenge : null;
    }

    public static function validSignature(string $rawBody, string $header): bool
    {
        $secret = (string) Env::get('WHATSAPP_APP_SECRET', '');
        return $secret !== '' && str_starts_with($header, 'sha256=') && hash_equals('sha256=' . hash_hmac('sha256', $rawBody, $secret), $header);
    }

    /** @return array{updated:int,stops:int} */
    public function handleWebhook(string $rawBody, string $signature): array
    {
        if (!self::validSignature($rawBody, $signature)) {
            throw HttpException::forbidden();
        }
        $data = json_decode($rawBody, true, 16);
        $out = ['updated' => 0, 'stops' => 0];
        if (!is_array($data)) {
            return $out;
        }
        foreach ((array) ($data['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $v = $change['value'] ?? [];
                foreach ((array) ($v['statuses'] ?? []) as $s) {
                    $out['updated'] += $this->applyStatus((string) ($s['id'] ?? ''), (string) ($s['status'] ?? ''), (string) ($s['errors'][0]['code'] ?? ''));
                }
                foreach ((array) ($v['messages'] ?? []) as $msg) {
                    $text = mb_strtoupper(trim((string) ($msg['text']['body'] ?? '')));
                    $text = strtr($text, ['Ê' => 'E', 'É' => 'E', 'È' => 'E', 'Â' => 'A']);
                    $from = preg_replace('/\D/', '', (string) ($msg['from'] ?? ''));
                    if ($from !== '' && in_array($text, self::STOP_WORDS, true)) {
                        $out['stops'] += $this->stopByPhone($from);
                    }
                }
            }
        }
        return $out;
    }

    private function applyStatus(string $providerId, string $status, string $errorCode): int
    {
        $map = ['sent' => 'SENT', 'delivered' => 'DELIVERED', 'read' => 'READ', 'failed' => 'FAILED'];
        $new = $map[$status] ?? null;
        $m = $providerId === '' ? null : $this->db->one('SELECT id, status, delivered_at FROM whatsapp_messages WHERE provider_message_id = ?', [$providerId]);
        if ($new === null || $m === null) {
            return 0;
        }
        $now = gmdate('Y-m-d H:i:s');
        if ($new === 'FAILED') {
            if ($m['status'] === 'READ' || $m['status'] === 'FAILED') {
                return 0;
            }
            $this->db->update('whatsapp_messages', ['status' => 'FAILED', 'error' => 'prestataire' . ($errorCode !== '' ? ' ' . preg_replace('/\D/', '', $errorCode) : '')], ['id' => $m['id']]);
            return 1;
        }
        if ($m['status'] === 'FAILED' || self::RANK[$new] <= self::RANK[$m['status']]) {
            return 0; // jamais de retour en arrière ni de réactivation d'un échec
        }
        $upd = ['status' => $new];
        if ($new === 'DELIVERED' || $new === 'READ') {
            $upd['delivered_at'] = $m['delivered_at'] ?? $now;
        }
        if ($new === 'READ') {
            $upd['read_at'] = $now;
        }
        $this->db->update('whatsapp_messages', $upd, ['id' => $m['id']]);
        return 1;
    }

    private function stopByPhone(string $digits): int
    {
        $n = 0;
        foreach ($this->db->all('SELECT * FROM whatsapp_consents WHERE phone_hash = ? AND active_key = 1', [self::phoneHash($digits)]) as $c) {
            $this->revoke($c, 'STOP', null, null);
            $n++;
        }
        return $n;
    }

    // ---------- supervision (personnel) ----------

    /** @return array{counts:array<string,int>,failed:list<array<string,mixed>>,consents:list<array<string,mixed>>,active:int} */
    public function overview(Actor $actor): array
    {
        if (!$actor->can('whatsapp.view')) {
            throw HttpException::forbidden();
        }
        $since = gmdate('Y-m-d H:i:s', time() - 30 * 86400);
        $counts = array_fill_keys(array_keys(self::STATUSES), 0);
        foreach ($this->db->all('SELECT status, COUNT(*) AS n FROM whatsapp_messages WHERE created_at >= ? GROUP BY status', [$since]) as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }
        $consents = [];
        foreach ($this->db->all("SELECT c.uuid, c.status, c.phone_enc, c.activated_at, g.last_name, g.first_name FROM whatsapp_consents c JOIN guardians g ON g.id = c.guardian_id WHERE c.active_key = 1 ORDER BY c.updated_at DESC LIMIT 200") as $c) {
            $consents[] = ['uuid' => $c['uuid'], 'status' => $c['status'], 'activated_at' => $c['activated_at'], 'name' => $c['last_name'] . ' ' . $c['first_name'], 'phone' => self::mask($this->crypto->decrypt((string) $c['phone_enc'], 'whatsapp'))];
        }
        return [
            'counts' => $counts,
            'failed' => $this->db->all("SELECT kind, error, created_at FROM whatsapp_messages WHERE status = 'FAILED' ORDER BY id DESC LIMIT 20"),
            'consents' => $consents,
            'active' => (int) $this->db->value("SELECT COUNT(*) FROM whatsapp_consents WHERE status = 'ACTIVE' AND active_key = 1"),
        ];
    }
}
