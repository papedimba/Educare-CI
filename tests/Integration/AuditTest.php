<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Services\AuditLogger;
use Tests\TestCase;

final class AuditTest extends TestCase
{
    public function testSecretsAreRedactedFromAuditPayloads(): void
    {
        $u = $this->makeUser('aud@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client();
        $c->app->c->get(AuditLogger::class)->log('test.redact', (int) $u['id'], 'user', 1,
            ['password' => 'secret-1', 'nested' => ['mfa_secret' => 'JBSWY3DP', 'ok' => 'visible']],
            ['password_hash' => '$argon2id$xxx', 'token' => 'abc'], null, new Request('GET', '/', [], [], ['REMOTE_ADDR' => '10.1.2.3']));
        $row = $this->db->one("SELECT * FROM audit_logs WHERE action = 'test.redact'");
        $dump = $row['before_json'] . $row['after_json'];
        foreach (['secret-1', 'JBSWY3DP', 'argon2id', 'abc'] as $leak) {
            $this->assertStringNotContainsString($leak, $dump);
        }
        $this->assertStringContainsString('visible', $dump);
        $this->assertSame('10.1.2.3', $row['ip']);
    }

    public function testUserLifecycleIsAudited(): void
    {
        $dir = $this->makeUser('d@test.local', ['directeur_antenne'], ['SIEGE'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $siege = (string) $this->db->value("SELECT uuid FROM antennes WHERE code = 'SIEGE'");
        $c = $this->client()->loginAs($dir);
        $c->post('/admin/users', ['email' => 'cree@test.local', 'display_name' => 'Créé', 'roles' => [$this->roleUuid('secretaire')], 'antennes' => [$siege]]);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'user.created' AND user_id = ?", [$dir['id']]));
        // les échecs de connexion sont aussi tracés
        $this->client()->post('/login', ['email' => 'cree@test.local', 'password' => 'mauvais-mot-de-passe']);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login_failed'"));
    }
}
