<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Env;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\GuardianService;
use App\Services\Portal\NotificationService;
use App\Services\Portal\PortalAccess;
use App\Services\WhatsApp\CloudApiTransport;
use App\Services\WhatsApp\WhatsAppException;
use App\Services\WhatsApp\WhatsAppService;
use App\Services\WhatsApp\WhatsAppTransport;
use Tests\TestCase;

final class FakeWhatsAppTransport implements WhatsAppTransport
{
    /** @var list<array{to:string,template:string,params:list<string>,otp:bool}> */
    public array $sent = [];
    public ?WhatsAppException $fail = null;
    private int $n = 0;

    public function sendTemplate(string $toDigits, string $template, string $language, array $bodyParams = [], bool $otpButton = false): string
    {
        if ($this->fail !== null) {
            throw $this->fail;
        }
        $this->sent[] = ['to' => $toDigits, 'template' => $template, 'params' => $bodyParams, 'otp' => $otpButton];
        return 'wamid.TEST' . (++$this->n) . bin2hex(random_bytes(4));
    }
}

/** Phase 7h : notifications WhatsApp. Aucun appel réseau : transport simulé ; données fictives. */
final class WhatsAppTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private const SECRET = 'secret-test-webhook';
    private array $a;
    private array $dg;
    private array $teacher;
    private array $child;
    private array $parent;
    private array $parent2;
    private FakeWhatsAppTransport $fake;
    private WhatsAppService $svc;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['WHATSAPP_ENABLED' => '1', 'WHATSAPP_PHONE_NUMBER_ID' => '123456', 'WHATSAPP_ACCESS_TOKEN' => 'jeton-test-secret', 'WHATSAPP_APP_SECRET' => self::SECRET, 'WHATSAPP_VERIFY_TOKEN' => 'verif-test'] as $k => $v) {
            Env::set($k, $v);
        }
        $this->a = $this->makeAntenne('WA_A');
        $this->dg = $this->makeUser('dg@wa.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->teacher = $this->makeUser('ens@wa.local', ['enseignant'], ['WA_A'], self::MFA);
        $this->child = $this->child('WA-1', $this->a);
        [$this->parent] = $this->parent('p1@wa.local', $this->child);
        $child2 = $this->child('WA-2', $this->a);
        [$this->parent2] = $this->parent('p2@wa.local', $child2);
        $this->fake = new FakeWhatsAppTransport();
        $this->whatsAppTransport = $this->fake; // tous les clients du test partagent le faux transport
        $this->svc = $this->client()->app->c->get(WhatsAppService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.3.3.3']);
    }

    protected function tearDown(): void
    {
        foreach (['WHATSAPP_ENABLED' => '0', 'WHATSAPP_PHONE_NUMBER_ID' => '', 'WHATSAPP_ACCESS_TOKEN' => '', 'WHATSAPP_APP_SECRET' => '', 'WHATSAPP_VERIFY_TOKEN' => ''] as $k => $v) {
            Env::set($k, $v);
        }
        parent::tearDown();
    }

    private function child(string $mat, array $ant): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = $this->db->insert('children', ['uuid' => Uuid::v4(), 'matricule' => $mat, 'last_name' => 'FICTIF', 'first_name' => $mat, 'birth_date' => '2015-05-05', 'sex' => 'M', 'status' => 'INSCRIT', 'current_antenne_id' => $ant['id'], 'created_at' => $now, 'updated_at' => $now]);
        return $this->db->one('SELECT * FROM children WHERE id = ?', [$id]);
    }

    /** @return array{0:array<string,mixed>,1:int} */
    private function parent(string $email, array $child): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $gid = $this->db->insert('guardians', ['uuid' => Uuid::v4(), 'last_name' => 'PARENT', 'first_name' => substr($email, 0, 2), 'phone' => '+22500000000', 'email' => $email, 'created_at' => $now, 'updated_at' => $now]);
        $link = $this->db->insert('child_guardians', ['uuid' => Uuid::v4(), 'child_id' => $child['id'], 'guardian_id' => $gid, 'relationship' => 'MERE', 'has_parental_authority' => 1, 'is_financial_responsible' => 0, 'active_key' => 1, 'valid_from' => $now]);
        foreach (GuardianService::defaultPermissions(true, false) as $code => $granted) {
            $this->db->insert('guardian_permissions', ['child_guardian_id' => $link, 'permission_code' => $code, 'granted' => $granted ? 1 : 0, 'valid_from' => $now]);
        }
        $u = $this->makeUser($email, ['parent'], [], ['user_type' => 'GUARDIAN']);
        $this->db->update('guardians', ['user_id' => $u['id']], ['id' => $gid]);
        return [$u, $link];
    }

    private function actor(array $u): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $u['id'], $ac->permissionsFor((int) $u['id']), $ac->scopeFor((int) $u['id']));
    }

    private function fails(callable $fn, string $class = ValidationException::class): void
    {
        try {
            $fn();
            $this->fail('exception attendue');
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e, $e->getMessage());
        }
    }

    private function guardian(array $user): array
    {
        return $this->client()->app->c->get(PortalAccess::class)->guardianOf((int) $user['id']);
    }

    /** Responsable abonné (consentement actif) ; renvoie le consentement. */
    private function optIn(array $user, string $phone = '+225 01 02 03 04 05'): array
    {
        $g = $this->guardian($user);
        $this->svc->requestOptIn($g, (int) $user['id'], $phone, $this->req);
        $code = $this->fake->sent[array_key_last($this->fake->sent)]['params'][0];
        $this->svc->confirm($g, (int) $user['id'], $code, $this->req);
        return $this->db->one('SELECT * FROM whatsapp_consents WHERE guardian_id = ? AND active_key = 1', [$g['id']]);
    }

    private function notify(array $user): void
    {
        $this->client()->app->c->get(NotificationService::class)->notifyUser((int) $user['id'], 'Sujet', 'Corps', '/portal');
    }

    private function sign(string $body): array
    {
        return ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', $body, self::SECRET)];
    }

    private function webhook(array $payload, ?string $sig = null): int
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        try {
            $this->svc->handleWebhook($body, $sig ?? $this->sign($body)['X-Hub-Signature-256']);
        } catch (HttpException $e) {
            return $e->getCode() ?: 403;
        }
        return 200;
    }

    private function statusEvent(string $id, string $status, string $err = ''): array
    {
        return ['entry' => [['changes' => [['value' => ['statuses' => [['id' => $id, 'status' => $status] + ($err !== '' ? ['errors' => [['code' => (int) $err]]] : [])]]]]]]];
    }

    public function testNothingIsSentWhenNotConfigured(): void
    {
        Env::set('WHATSAPP_ENABLED', '0');
        $this->assertFalse(WhatsAppService::enabled());
        $this->fails(fn () => $this->svc->requestOptIn($this->guardian($this->parent), (int) $this->parent['id'], '+2250102030405', $this->req));
        $this->assertSame([], $this->fake->sent);
        $this->assertStringContainsString('pas encore disponible', $this->client()->loginAs($this->parent)->get('/portal/whatsapp')->body);
        $this->assertSame(['sent' => 0, 'failed' => 0, 'retry' => 0], $this->svc->processQueue());
        Env::set('WHATSAPP_APP_SECRET', '');
        $this->assertSame(404, $this->client()->get('/webhooks/whatsapp', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'verif-test', 'hub_challenge' => 'abc'])->status);
        $this->assertSame(404, $this->client()->post('/webhooks/whatsapp', [], false)->status);
    }

    public function testPhoneNormalization(): void
    {
        $this->assertSame('2250102030405', WhatsAppService::normalizePhone('+225 01 02 03 04 05'));
        $this->assertSame('2250102030405', WhatsAppService::normalizePhone('00225-01.02.03.04.05'));
        foreach (['0102030405', '', 'abc', '+12', '+225 01 02 03 04 05 06 07 08 09 10', '+0225123456789', '+225<script>'] as $bad) {
            $this->assertNull(WhatsAppService::normalizePhone($bad), $bad);
        }
    }

    public function testOptInRequiresProofOfNumber(): void
    {
        $g = $this->guardian($this->parent);
        $uid = (int) $this->parent['id'];
        $this->svc->requestOptIn($g, $uid, '+225 01 02 03 04 05', $this->req);
        $this->assertCount(1, $this->fake->sent);
        $this->assertSame('educare_code', $this->fake->sent[0]['template']);
        $this->assertTrue($this->fake->sent[0]['otp']);
        $this->assertSame('2250102030405', $this->fake->sent[0]['to']);
        $code = $this->fake->sent[0]['params'][0];
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);
        $row = $this->db->one('SELECT * FROM whatsapp_consents');
        $this->assertSame('PENDING', $row['status']);
        $this->assertStringNotContainsString('2250102030405', (string) $row['phone_enc'], 'numéro chiffré');
        $this->assertStringNotContainsString($code, (string) $row['code_hash'], 'code haché');
        $this->assertSame('SENT', $this->db->value("SELECT status FROM whatsapp_messages WHERE kind = 'CODE'"));
        // pas d'abonnement avant la preuve : une notification ne part pas
        $this->notify($this->parent);
        $this->assertSame(0, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE kind = 'NOTIFICATION'"));
        $this->fails(fn () => $this->svc->confirm($g, $uid, '000000' === $code ? '111111' : '000000', $this->req));
        $this->assertSame(1, $this->n('SELECT code_attempts FROM whatsapp_consents'));
        $this->fails(fn () => $this->svc->confirm($g, $uid, 'abcdef', $this->req));
        $this->svc->confirm($g, $uid, $code, $this->req);
        $this->assertSame('ACTIVE', $this->db->value('SELECT status FROM whatsapp_consents'));
        $this->assertNull($this->db->value('SELECT code_hash FROM whatsapp_consents'));
        $this->fails(fn () => $this->svc->requestOptIn($g, $uid, '+2250999999999', $this->req)); // déjà actif
        $this->assertStringContainsString('+225', (string) $this->svc->consentOf((int) $g['id'])['phone_masked']);
        $this->assertStringNotContainsString('0102030405', (string) $this->svc->consentOf((int) $g['id'])['phone_masked']);
    }

    public function testCodeExpiryAttemptsAndRateLimit(): void
    {
        $g = $this->guardian($this->parent);
        $uid = (int) $this->parent['id'];
        $this->svc->requestOptIn($g, $uid, '+2250102030405', $this->req);
        $code = $this->fake->sent[0]['params'][0];
        for ($i = 0; $i < WhatsAppService::CODE_MAX_ATTEMPTS; $i++) {
            $this->fails(fn () => $this->svc->confirm($g, $uid, $code === '123456' ? '654321' : '123456', $this->req));
        }
        $this->fails(fn () => $this->svc->confirm($g, $uid, $code, $this->req)); // trop d'essais : même le bon code est refusé
        $this->assertSame('REVOKED', $this->db->value('SELECT status FROM whatsapp_consents'));
        $this->svc->requestOptIn($g, $uid, '+2250102030405', $this->req);
        $this->db->execute("UPDATE whatsapp_consents SET code_expires_at = ? WHERE status = 'PENDING'", [gmdate('Y-m-d H:i:s', time() - 5)]);
        $code2 = $this->fake->sent[1]['params'][0];
        $this->fails(fn () => $this->svc->confirm($g, $uid, $code2, $this->req)); // expiré
        $this->svc->requestOptIn($g, $uid, '+2250102030405', $this->req); // 3e code de l'heure
        $this->fails(fn () => $this->svc->requestOptIn($g, $uid, '+2250102030405', $this->req)); // 4e refusé
        $this->assertCount(3, $this->fake->sent);
        $this->fails(fn () => $this->svc->requestOptIn($this->guardian($this->parent2), (int) $this->parent2['id'], 'pas-un-numero', $this->req));
    }

    public function testTransportFailureLeavesNoConsent(): void
    {
        $this->fake->fail = new WhatsAppException('refus', true);
        $this->fails(fn () => $this->svc->requestOptIn($this->guardian($this->parent), (int) $this->parent['id'], '+2250102030405', $this->req));
        $this->assertSame(0, $this->n("SELECT COUNT(*) FROM whatsapp_consents WHERE active_key = 1"));
        $this->assertSame('FAILED', $this->db->value("SELECT status FROM whatsapp_messages WHERE kind = 'CODE'"));
    }

    public function testNotificationsAreGenericAndNeverClaimDelivery(): void
    {
        $c = $this->optIn($this->parent);
        $this->notify($this->parent);
        $this->notify($this->parent2); // non abonné
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE kind = 'NOTIFICATION'"));
        $this->assertSame(['sent' => 1, 'failed' => 0, 'retry' => 0], $this->svc->processQueue());
        $last = $this->fake->sent[array_key_last($this->fake->sent)];
        $this->assertSame('educare_notification', $last['template']);
        $this->assertSame([], $last['params'], 'aucune variable : message générique');
        $this->assertSame('2250102030405', $last['to']);
        $m = $this->db->one("SELECT * FROM whatsapp_messages WHERE kind = 'NOTIFICATION'");
        $this->assertSame('SENT', $m['status'], 'accepté ≠ remis');
        $this->assertNull($m['delivered_at']);
        $this->assertNotNull($m['provider_message_id']);
        $this->assertSame(0, $this->svc->processQueue()['sent']);
        // plafond quotidien
        for ($i = 0; $i < 8; $i++) {
            $this->notify($this->parent);
        }
        $this->assertSame(WhatsAppService::DAILY_CAP, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE kind = 'NOTIFICATION'"));
        $this->assertSame(9, $this->n("SELECT COUNT(*) FROM notifications WHERE user_id = {$this->parent['id']} AND channel = 'PORTAL'"), 'le portail reçoit tout');
        // retrait du consentement : les messages en file échouent, plus rien ne part
        $this->svc->stop($this->guardian($this->parent), (int) $this->parent['id'], $this->req);
        $this->assertSame(0, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE status = 'QUEUED'"));
        $before = count($this->fake->sent);
        $this->notify($this->parent);
        $this->svc->processQueue();
        $this->assertCount($before, $this->fake->sent);
        $this->fails(fn () => $this->svc->stop($this->guardian($this->parent), (int) $this->parent['id'], $this->req)); // rien à retirer
        $this->assertSame('PARENT', $this->db->value('SELECT revoked_reason FROM whatsapp_consents WHERE id = ?', [$c['id']]));
    }

    public function testRetriesAndPermanentFailures(): void
    {
        $this->optIn($this->parent);
        $this->notify($this->parent);
        $this->fake->fail = new WhatsAppException('réseau', false);
        $this->assertSame(1, $this->svc->processQueue()['retry']);
        $this->assertSame('QUEUED', $this->db->value("SELECT status FROM whatsapp_messages WHERE kind = 'NOTIFICATION'"));
        $this->assertSame(0, $this->svc->processQueue()['retry'], 'pas avant le délai');
        for ($i = 0; $i < 6; $i++) {
            $this->db->execute("UPDATE whatsapp_messages SET next_attempt_at = ? WHERE kind = 'NOTIFICATION' AND status = 'QUEUED'", [gmdate('Y-m-d H:i:s', time() - 1)]);
            $this->svc->processQueue();
        }
        $this->assertSame('FAILED', $this->db->value("SELECT status FROM whatsapp_messages WHERE kind = 'NOTIFICATION'"));
        $this->notify($this->parent);
        $this->fake->fail = new WhatsAppException('numéro invalide', true);
        $this->assertSame(1, $this->svc->processQueue()['failed']);
        $this->assertSame(2, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE kind = 'NOTIFICATION' AND status = 'FAILED'"));
    }

    public function testWebhookVerificationAndSignature(): void
    {
        $get = fn (array $q) => $this->client()->get('/webhooks/whatsapp', $q)->status;
        $this->assertSame(200, $get(['hub_mode' => 'subscribe', 'hub_verify_token' => 'verif-test', 'hub_challenge' => 'abc123']));
        $this->assertSame('abc123', $this->client()->get('/webhooks/whatsapp', ['hub_mode' => 'subscribe', 'hub_verify_token' => 'verif-test', 'hub_challenge' => 'abc123'])->body);
        $this->assertSame(404, $get(['hub_mode' => 'subscribe', 'hub_verify_token' => 'faux', 'hub_challenge' => 'abc123']));
        $this->assertSame(404, $get(['hub_mode' => 'subscribe', 'hub_verify_token' => 'verif-test', 'hub_challenge' => '<script>']));
        $this->assertSame(404, $get([]));
        $this->assertSame(403, $this->webhook($this->statusEvent('x', 'delivered'), 'sha256=' . str_repeat('0', 64)));
        $this->assertSame(403, $this->webhook($this->statusEvent('x', 'delivered'), ''));
        $this->assertTrue(WhatsAppService::validSignature('{}', 'sha256=' . hash_hmac('sha256', '{}', self::SECRET)));
        $this->assertFalse(WhatsAppService::validSignature('{"a":1}', 'sha256=' . hash_hmac('sha256', '{}', self::SECRET)));
        // via HTTP : pas de CSRF, signature obligatoire
        $body = json_encode($this->statusEvent('inconnu', 'delivered'));
        $http = fn (string $sig) => $this->client()->app->handle(new Request('POST', '/webhooks/whatsapp', [], [], ['REMOTE_ADDR' => '10.4.4.4', 'HTTP_X_HUB_SIGNATURE_256' => $sig], [], [], $body))->status;
        $this->assertSame(403, $http('sha256=bad'));
        $this->assertSame(200, $http('sha256=' . hash_hmac('sha256', $body, self::SECRET)));
    }

    public function testDeliveryOnlyOnSignedConfirmationAndNeverRegresses(): void
    {
        $this->optIn($this->parent);
        $this->notify($this->parent);
        $this->svc->processQueue();
        $pid = (string) $this->db->value("SELECT provider_message_id FROM whatsapp_messages WHERE kind = 'NOTIFICATION'");
        $st = fn () => (string) $this->db->value('SELECT status FROM whatsapp_messages WHERE provider_message_id = ?', [$pid]);
        $this->assertSame('SENT', $st());
        $this->assertSame(200, $this->webhook($this->statusEvent($pid, 'delivered')));
        $this->assertSame('DELIVERED', $st());
        $this->assertNotNull($this->db->value('SELECT delivered_at FROM whatsapp_messages WHERE provider_message_id = ?', [$pid]));
        $this->webhook($this->statusEvent($pid, 'sent')); // événement tardif
        $this->assertSame('DELIVERED', $st());
        $this->webhook($this->statusEvent($pid, 'read'));
        $this->assertSame('READ', $st());
        $this->webhook($this->statusEvent($pid, 'failed', '131026'));
        $this->assertSame('READ', $st(), 'un message lu ne devient pas échec');
        $this->webhook($this->statusEvent('wamid.inconnu', 'read'));
        $this->assertSame(0, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE provider_message_id = 'wamid.inconnu'"));
        // échec signalé par le prestataire
        $this->notify($this->parent);
        $this->svc->processQueue();
        $pid2 = (string) $this->db->value("SELECT provider_message_id FROM whatsapp_messages WHERE kind = 'NOTIFICATION' AND status = 'SENT'");
        $this->webhook($this->statusEvent($pid2, 'failed', '131026'));
        $this->assertSame('FAILED', $this->db->value('SELECT status FROM whatsapp_messages WHERE provider_message_id = ?', [$pid2]));
        $this->webhook($this->statusEvent($pid2, 'delivered'));
        $this->assertSame('FAILED', $this->db->value('SELECT status FROM whatsapp_messages WHERE provider_message_id = ?', [$pid2]), 'un échec ne se réactive pas');
    }

    public function testSqlRefusesFakeDeliveryProof(): void
    {
        $this->optIn($this->parent);
        $this->notify($this->parent);
        $this->expectException(\PDOException::class);
        $this->db->execute("UPDATE whatsapp_messages SET status = 'DELIVERED' WHERE kind = 'NOTIFICATION'"); // ni identifiant prestataire ni date de remise
    }

    public function testStopKeywordRevokesOnlyTheSenderNumber(): void
    {
        $this->optIn($this->parent, '+225 01 02 03 04 05');
        $this->optIn($this->parent2, '+225 07 08 09 10 11');
        $msg = fn (string $from, string $text) => ['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'text' => ['body' => $text]]]]]]]]];
        $this->webhook($msg('2250102030405', 'merci'));
        $this->assertSame(2, $this->n("SELECT COUNT(*) FROM whatsapp_consents WHERE status = 'ACTIVE'"), 'un autre texte ne désabonne pas');
        $this->webhook($msg('2250999999999', 'STOP'));
        $this->assertSame(2, $this->n("SELECT COUNT(*) FROM whatsapp_consents WHERE status = 'ACTIVE'"), 'numéro inconnu');
        $this->webhook($msg('2250102030405', ' stop '));
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM whatsapp_consents WHERE status = 'ACTIVE'"));
        $this->assertSame('STOP', $this->db->value("SELECT revoked_reason FROM whatsapp_consents WHERE status = 'REVOKED'"));
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM audit_logs WHERE action = 'whatsapp.revoked_stop'"));
        $this->webhook($msg('2250708091011', 'Arrêt'));
        $this->assertSame(0, $this->n("SELECT COUNT(*) FROM whatsapp_consents WHERE status = 'ACTIVE'"));
    }

    public function testGuardsAtServiceLevel(): void
    {
        $c = $this->optIn($this->parent);
        $this->fails(fn () => $this->svc->revokeByStaff($this->actor($this->teacher), $c['uuid'], $this->req), HttpException::class);
        $this->assertSame('ACTIVE', $this->db->value('SELECT status FROM whatsapp_consents WHERE id = ?', [$c['id']]));
        // service désactivé : aucune mise en file malgré un consentement actif
        Env::set('WHATSAPP_ENABLED', '0');
        $this->notify($this->parent);
        $this->assertSame(0, $this->n("SELECT COUNT(*) FROM whatsapp_messages WHERE kind = 'NOTIFICATION'"));
        Env::set('WHATSAPP_ENABLED', '1');
        // consentement retiré en parallèle (course) : le message déjà en file ne part pas
        $this->notify($this->parent);
        $this->db->execute("UPDATE whatsapp_consents SET status = 'REVOKED', active_key = NULL, revoked_at = UTC_TIMESTAMP(), revoked_reason = 'STOP' WHERE id = ?", [$c['id']]);
        $before = count($this->fake->sent);
        $this->assertSame(1, $this->svc->processQueue()['failed']);
        $this->assertCount($before, $this->fake->sent);
        // droits portés par le service lui-même
        $teacher = $this->actor($this->teacher);
        $this->fails(fn () => $this->svc->overview($teacher), HttpException::class);
        $this->fails(fn () => $this->svc->revokeByStaff($teacher, Uuid::v4(), $this->req), HttpException::class);
        $this->fails(fn () => $this->svc->revokeByStaff($this->actor($this->dg), Uuid::v4(), $this->req), HttpException::class); // consentement inconnu
        $assist = $this->makeUser('assist@wa.local', ['assistant_direction'], ['WA_A'], self::MFA);
        $this->assertArrayHasKey('counts', $this->svc->overview($this->actor($assist)));
        $this->fails(fn () => $this->svc->revokeByStaff($this->actor($assist), $c['uuid'], $this->req), HttpException::class); // voir ≠ retirer
    }

    public function testPortalAndStaffPages(): void
    {
        $c = $this->client()->loginAs($this->parent);
        $this->assertStringContainsString('aucune information sur votre enfant', $c->get('/portal/whatsapp')->body);
        $c->post('/portal/whatsapp/start', ['phone' => '+225 01 02 03 04 05']);
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM whatsapp_consents WHERE status = 'PENDING'"));
        $this->assertStringContainsString('code à 6 chiffres', $c->get('/portal/whatsapp')->body);
        $c->post('/portal/whatsapp/confirm', ['code' => $this->fake->sent[0]['params'][0]]);
        $page = $c->get('/portal/whatsapp')->body;
        $this->assertStringContainsString('WhatsApp est activé', $page);
        $this->assertStringNotContainsString('0102030405', $page, 'numéro masqué');
        // le personnel n'accède pas à l'espace parent ; les non habilités ne voient pas la supervision
        $this->assertContains($this->client()->loginAs($this->dg)->get('/portal/whatsapp')->status, [403, 404]);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get('/whatsapp')->status);
        $admin = $this->client()->loginAs($this->dg);
        $body = $admin->get('/whatsapp')->body;
        $this->assertStringContainsString('1 responsable(s) abonné(s)', $body);
        $this->assertStringNotContainsString('0102030405', $body);
        $uuid = (string) $this->db->value('SELECT uuid FROM whatsapp_consents');
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->post("/whatsapp/consents/$uuid/revoke", [])->status);
        $admin->post("/whatsapp/consents/$uuid/revoke", []);
        $this->assertSame('STAFF', $this->db->value('SELECT revoked_reason FROM whatsapp_consents'));
        // un compte parent ne peut pas retirer le consentement d'un autre
        $this->assertSame(403, $this->client()->loginAs($this->parent2)->post("/whatsapp/consents/$uuid/revoke", [])->status);
    }

    public function testCloudApiTransportPayloadAndErrors(): void
    {
        $seen = [];
        $ok = new CloudApiTransport('555', 'TOKEN-SECRET', 'v21.0', function (string $url, array $h, string $body) use (&$seen): array {
            $seen = ['url' => $url, 'headers' => $h, 'body' => json_decode($body, true)];
            return [200, '{"messages":[{"id":"wamid.ABC"}]}'];
        });
        $this->assertSame('wamid.ABC', $ok->sendTemplate('2250102030405', 'educare_code', 'fr', ['123456'], true));
        $this->assertSame('https://graph.facebook.com/v21.0/555/messages', $seen['url']);
        $this->assertContains('Authorization: Bearer TOKEN-SECRET', $seen['headers']);
        $this->assertSame('template', $seen['body']['type']);
        $this->assertSame('2250102030405', $seen['body']['to']);
        $this->assertSame('fr', $seen['body']['template']['language']['code']);
        $this->assertSame('123456', $seen['body']['template']['components'][0]['parameters'][0]['text']);
        $this->assertSame('button', $seen['body']['template']['components'][1]['type']);
        $ok->sendTemplate('2250102030405', 'educare_notification', 'fr');
        $this->assertArrayNotHasKey('components', $seen['body']['template'], 'gabarit sans variable');
        foreach ([[401, true], [400, true], [429, false], [500, false], [0, false]] as [$status, $permanent]) {
            $t = new CloudApiTransport('555', 'TOKEN-SECRET', 'v21.0', static fn (): array => [$status, '{"error":{"code":190,"message":"Invalid OAuth access token TOKEN-SECRET"}}']);
            try {
                $t->sendTemplate('2250102030405', 'x', 'fr');
                $this->fail('exception attendue');
            } catch (WhatsAppException $e) {
                $this->assertSame($permanent, $e->permanent, (string) $status);
                $this->assertStringNotContainsString('TOKEN-SECRET', $e->getMessage(), 'le jeton ne fuit pas');
            }
        }
        $this->fails(fn () => (new CloudApiTransport('', '', 'v21.0', static fn (): array => [200, '{}']))->sendTemplate('225', 'x', 'fr'), WhatsAppException::class);
        $this->fails(fn () => (new CloudApiTransport('555', 't', 'v21.0', static fn (): array => [200, '{"nope":1}']))->sendTemplate('225', 'x', 'fr'), WhatsAppException::class);
    }

    private function n(string $sql): int
    {
        return (int) $this->db->value($sql);
    }
}
