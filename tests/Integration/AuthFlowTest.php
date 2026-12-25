<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Crypto;
use App\Core\Csrf;
use App\Services\Auth\Totp;
use Tests\TestCase;

final class AuthFlowTest extends TestCase
{
    public function testSuccessfulLoginRegeneratesSessionAndAudits(): void
    {
        $u = $this->makeUser('ok@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client();
        $r = $c->post('/login', ['email' => 'OK@test.local', 'password' => self::PASSWORD]);
        $this->assertSame(302, $r->status);
        $this->assertSame('/', $r->headers['Location']);
        $this->assertSame((int) $u['id'], $c->session->get('uid'));
        $this->assertGreaterThan(0, $c->session->regenerations, 'ID de session régénéré à la connexion');
        $this->assertSame(200, $c->get('/')->status);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.login' AND user_id = ?", [$u['id']]));
    }

    public function testWrongPasswordAndUnknownUserGiveIdenticalResponse(): void
    {
        $this->makeUser('real@test.local', ['secretaire'], ['SIEGE']);
        $c1 = $this->client();
        $a = $c1->post('/login', ['email' => 'real@test.local', 'password' => 'faux-mot-de-passe-1']);
        $c2 = $this->client();
        $b = $c2->post('/login', ['email' => 'inconnu@test.local', 'password' => 'faux-mot-de-passe-1']);
        $this->assertSame($a->status, $b->status);
        $this->assertSame($a->headers['Location'], $b->headers['Location']);
        $this->assertSame($c1->session->pullFlash(), $c2->session->pullFlash());
        $this->assertNull($c1->session->get('uid'));
    }

    public function testLockoutAfterRepeatedFailuresEvenWithCorrectPassword(): void
    {
        $this->makeUser('lock@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client();
        for ($i = 0; $i < 5; $i++) {
            $c->post('/login', ['email' => 'lock@test.local', 'password' => 'mauvais-mot-de-passe']);
        }
        $r = $c->post('/login', ['email' => 'lock@test.local', 'password' => self::PASSWORD]);
        $this->assertSame('/login', $r->headers['Location']);
        $this->assertNull($c->session->get('uid'));
    }

    public function testCsrfIsRequiredOnPost(): void
    {
        $this->makeUser('csrf@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client();
        $this->assertSame(419, $c->post('/login', ['email' => 'csrf@test.local', 'password' => self::PASSWORD], false)->status);
        $this->assertSame(419, $c->post('/login', ['email' => 'csrf@test.local', 'password' => self::PASSWORD, '_token' => 'faux'], false)->status);
    }

    public function testDisabledUserCannotLoginAndExistingSessionIsKilled(): void
    {
        $u = $this->makeUser('dis@test.local', ['secretaire'], ['SIEGE'], ['status' => 'DISABLED']);
        $c = $this->client();
        $c->post('/login', ['email' => 'dis@test.local', 'password' => self::PASSWORD]);
        $this->assertNull($c->session->get('uid'));

        $u2 = $this->makeUser('act@test.local', ['secretaire'], ['SIEGE']);
        $c2 = $this->client()->loginAs($u2);
        $this->assertSame(200, $c2->get('/')->status);
        $this->db->update('users', ['status' => 'DISABLED'], ['id' => $u2['id']]);
        $this->assertSame('/login', $c2->get('/')->headers['Location']);
    }

    public function testIdleAndAbsoluteTimeouts(): void
    {
        $u = $this->makeUser('idle@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        $c->session->set('last_activity', time() - 1801);
        $this->assertSame('/login', $c->get('/')->headers['Location']);

        $c = $this->client()->loginAs($u);
        $c->session->set('auth_at', time() - 43201);
        $this->assertSame('/login', $c->get('/')->headers['Location']);
    }

    public function testForcedPasswordChangeBlocksEverythingElse(): void
    {
        $u = $this->makeUser('force@test.local', ['secretaire'], ['SIEGE'], ['must_change_password' => 1]);
        $c = $this->client()->loginAs($u);
        $this->assertSame('/password/change', $c->get('/')->headers['Location']);
        $this->assertSame(200, $c->get('/password/change')->status);
        // mot de passe faible refusé
        $this->assertSame(422, $c->post('/password/change', ['new_password' => 'court', 'new_password_confirm' => 'court'])->status);
        // bon mot de passe accepté
        $new = 'Nouvelle-Phrase-Solide-52';
        $r = $c->post('/password/change', ['new_password' => $new, 'new_password_confirm' => $new]);
        $this->assertSame('/', $r->headers['Location']);
        $this->assertSame(200, $c->get('/')->status);
    }

    public function testPasswordChangeInvalidatesOtherSessions(): void
    {
        $u = $this->makeUser('multi@test.local', ['secretaire'], ['SIEGE']);
        $a = $this->client()->loginAs($u);
        $b = $this->client()->loginAs($u);
        $this->assertSame(200, $b->get('/')->status);
        $new = 'Autre-Phrase-Robuste-77';
        $a->post('/password/change', ['current_password' => self::PASSWORD, 'new_password' => $new, 'new_password_confirm' => $new]);
        $this->assertSame(200, $a->get('/')->status, 'la session qui change le mot de passe reste valide');
        $this->assertSame('/login', $b->get('/')->headers['Location'], 'les autres sessions sont révoquées');
    }

    public function testMfaFlowWithReplayProtectionAndBackupCode(): void
    {
        $c = $this->client();
        $crypto = $c->app->c->get(Crypto::class);
        $secret = Totp::generateSecret();
        $u = $this->makeUser('mfa@test.local', ['directeur_general'], ['ALL'], [
            'mfa_enabled' => 1, 'mfa_secret' => $crypto->encrypt($secret, 'mfa'),
        ]);
        $this->db->insert('mfa_backup_codes', ['user_id' => $u['id'], 'code_hash' => hash('sha256', 'abcd1234')]);

        $r = $c->post('/login', ['email' => 'mfa@test.local', 'password' => self::PASSWORD]);
        $this->assertSame('/mfa', $r->headers['Location']);
        $this->assertNull($c->session->get('uid'), 'pas connecté avant le 2e facteur');
        $this->assertSame('/login', $c->get('/')->headers['Location']);

        $this->assertSame('/mfa', $c->post('/mfa', ['code' => '000000'])->headers['Location']);
        $this->assertNull($c->session->get('uid'));

        $code = Totp::code($secret, time());
        $this->assertSame('/', $c->post('/mfa', ['code' => $code])->headers['Location']);
        $this->assertSame((int) $u['id'], $c->session->get('uid'));

        // Rejeu du même code sur une autre session : refusé
        $c2 = $this->client();
        $c2->post('/login', ['email' => 'mfa@test.local', 'password' => self::PASSWORD]);
        $c2->post('/mfa', ['code' => $code]);
        $this->assertNull($c2->session->get('uid'), 'un code TOTP ne sert qu\'une fois');

        // Code de secours : valable une seule fois
        $c3 = $this->client();
        $c3->post('/login', ['email' => 'mfa@test.local', 'password' => self::PASSWORD]);
        $c3->post('/mfa', ['code' => 'abcd-1234']);
        $this->assertSame((int) $u['id'], $c3->session->get('uid'));
        $c4 = $this->client();
        $c4->post('/login', ['email' => 'mfa@test.local', 'password' => self::PASSWORD]);
        $c4->post('/mfa', ['code' => 'abcd-1234']);
        $this->assertNull($c4->session->get('uid'));
    }

    public function testSelfServiceMfaNeedsPasswordAndRespectsRoleRequirement(): void
    {
        $u = $this->makeUser('self@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        $c->get('/mfa/setup');
        $secret = $c->session->get('mfa_setup_secret');
        $this->assertSame(200, $c->post('/mfa/setup', ['code' => Totp::code($secret, time())])->status);

        // une fois active, impossible de la remplacer sans re-saisir le mot de passe
        $this->assertSame('/security/2fa', $c->get('/mfa/setup')->headers['Location']);
        $this->assertSame('/security/2fa', $c->post('/mfa/setup', ['code' => '000000'])->headers['Location']);
        $this->assertSame(200, $c->get('/security/2fa')->status);
        $c->post('/security/2fa', ['action' => 'disable', 'password' => 'faux']);
        $this->assertSame(1, (int) $this->db->value('SELECT mfa_enabled FROM users WHERE id = ?', [$u['id']]));

        $this->assertStringContainsString('secours', $c->post('/security/2fa', ['action' => 'codes', 'password' => self::PASSWORD])->body);
        $this->assertSame('/mfa/setup', $c->post('/security/2fa', ['action' => 'renew', 'password' => self::PASSWORD])->headers['Location']);
        $this->assertSame(200, $c->get('/mfa/setup')->status);
        $this->assertNotSame($secret, $c->session->get('mfa_setup_secret'));

        $c->post('/security/2fa', ['action' => 'disable', 'password' => self::PASSWORD]);
        $this->assertSame(0, (int) $this->db->value('SELECT mfa_enabled FROM users WHERE id = ?', [$u['id']]));
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM mfa_backup_codes WHERE user_id = ?', [$u['id']]));

        // rôle qui l'exige : désactivation refusée
        $this->db->update('roles', ['requires_mfa' => 1], ['code' => 'secretaire']);
        $this->db->update('users', ['mfa_enabled' => 1, 'mfa_secret' => 'x'], ['id' => $u['id']]);
        $c->post('/security/2fa', ['action' => 'disable', 'password' => self::PASSWORD]);
        $this->assertSame(1, (int) $this->db->value('SELECT mfa_enabled FROM users WHERE id = ?', [$u['id']]));
    }

    public function testAdminChangesStaffRolesButNeverGivesStaffRoleToAParent(): void
    {
        $admin = $this->makeUser('boss@test.local', ['super_admin'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $u = $this->makeUser('emp@test.local', ['secretaire'], ['SIEGE']);
        $role = $this->db->one("SELECT id, uuid FROM roles WHERE code = 'comptable'");
        $antenne = $this->db->value('SELECT uuid FROM antennes LIMIT 1');
        $c = $this->client()->loginAs($admin);
        $this->assertStringContainsString('Modifier (rôles)', $c->get('/admin/users')->body);
        $this->assertSame(302, $c->post('/admin/users/' . $u['uuid'], ['display_name' => 'Employé', 'roles' => [$role['uuid']], 'antennes' => [$antenne]])->status);
        $this->assertSame([(int) $role['id']], array_map('intval', array_column($this->db->all('SELECT role_id FROM user_roles WHERE user_id = ? AND valid_to IS NULL', [$u['id']]), 'role_id')));

        $parent = $this->makeUser('papa@test.local', ['parent'], [], ['user_type' => 'GUARDIAN']);
        $before = $this->db->all('SELECT role_id FROM user_roles WHERE user_id = ?', [$parent['id']]);
        $this->assertSame(302, $c->post('/admin/users/' . $parent['uuid'], ['display_name' => 'Papa', 'roles' => [$role['uuid']], 'antennes' => [$antenne]])->status);
        $this->assertSame($before, $this->db->all('SELECT role_id FROM user_roles WHERE user_id = ?', [$parent['id']]));
    }

    public function testRoleRequiringMfaIsForcedToSetItUp(): void
    {
        $u = $this->makeUser('must@test.local', ['comptable'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        $this->assertSame('/mfa/setup', $c->get('/')->headers['Location']);
        $page = $c->get('/mfa/setup');
        $this->assertSame(200, $page->status);

        $secret = $c->session->get('mfa_setup_secret');
        $this->assertIsString($secret);
        $this->assertSame('/mfa/setup', $c->post('/mfa/setup', ['code' => '123456'])->headers['Location'] ?? null);
        $r = $c->post('/mfa/setup', ['code' => Totp::code($secret, time())]);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('Codes de secours', $r->body);
        $row = $this->db->one('SELECT mfa_enabled, mfa_secret FROM users WHERE id = ?', [$u['id']]);
        $this->assertSame(1, (int) $row['mfa_enabled']);
        $this->assertStringStartsWith('v', $row['mfa_secret'], 'secret chiffré en base');
        $this->assertStringNotContainsString($secret, $row['mfa_secret']);
        $this->assertSame(10, (int) $this->db->value('SELECT COUNT(*) FROM mfa_backup_codes WHERE user_id = ?', [$u['id']]));
        $this->assertSame(200, $c->get('/')->status);
    }

    public function testTemporaryPasswordMustBeChangedBeforeMfaSetup(): void
    {
        $u = $this->makeUser('both@test.local', ['comptable'], ['SIEGE'], ['must_change_password' => 1]);
        $c = $this->client()->loginAs($u);
        $this->assertSame('/password/change', $c->get('/')->headers['Location']);
        $this->assertSame('/password/change', $c->get('/mfa/setup')->headers['Location'], 'pas de 2FA tant que le mot de passe temporaire existe');
        $new = 'Cheval-Lanterne-Rivage-88';
        $this->assertSame('/', $c->post('/password/change', ['new_password' => $new, 'new_password_confirm' => $new])->headers['Location']);
        $this->assertSame('/mfa/setup', $c->get('/')->headers['Location']);
    }

    public function testLogoutDestroysSession(): void
    {
        $u = $this->makeUser('out@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        $r = $c->post('/logout');
        $this->assertSame('/login', $r->headers['Location']);
        $this->assertNull($c->session->get('uid'));
    }

    public function testAdminMfaCanBeSuspendedAndRestoredFromTheConsole(): void
    {
        $admin = $this->makeUser('adm@test.local', ['super_admin'], ['SIEGE'], ['mfa_enabled' => 1]);
        $cashier = $this->makeUser('caisse@test.local', ['caissier'], ['SIEGE'], ['mfa_enabled' => 1]);
        $auth = $this->client()->app->c->get(\App\Services\Auth\AuthService::class);
        $this->assertSame(1, $auth->setAdminMfa(false));
        $this->assertSame(0, (int) $this->db->value('SELECT mfa_enabled FROM users WHERE id = ?', [$admin['id']]));
        $this->assertSame(1, (int) $this->db->value('SELECT mfa_enabled FROM users WHERE id = ?', [$cashier['id']]), 'les autres rôles ne changent pas');
        $this->assertFalse($auth->mfaRequired((int) $admin['id']));
        $this->assertTrue($auth->mfaRequired((int) $cashier['id']));
        $auth->setAdminMfa(true);
        $this->assertTrue($auth->mfaRequired((int) $admin['id']));
    }

    public function testAdminMfaSwitchOnRolesPageNeedsFullRightsAndPassword(): void
    {
        $admin = $this->makeUser('sw@test.local', ['super_admin'], ['SIEGE']);
        $c = $this->client()->loginAs($admin);
        $this->db->update('users', ['mfa_enabled' => 1, 'mfa_secret' => null], ['id' => $admin['id']]);
        $required = fn (): int => (int) $this->db->value("SELECT requires_mfa FROM roles WHERE code = 'super_admin'");
        $this->assertStringContainsString('Désactiver la 2FA', $c->get('/admin/roles')->body);
        $c->post('/admin/roles/admin-mfa', ['required' => '0', 'password' => 'faux-mot-de-passe-1']);
        $this->assertSame(1, $required());
        $c->post('/admin/roles/admin-mfa', ['required' => '0', 'password' => self::PASSWORD]);
        $this->assertSame(0, $required());
        $this->assertStringContainsString('Rendre la 2FA obligatoire', $c->get('/admin/roles')->body);
        $other = $this->client()->loginAs($this->makeUser('sec2@test.local', ['secretaire'], ['SIEGE']));
        $this->assertSame(403, $other->post('/admin/roles/admin-mfa', ['required' => '1', 'password' => self::PASSWORD])->status);
        $c->post('/admin/roles/admin-mfa', ['required' => '1', 'password' => self::PASSWORD]);
        $this->assertSame(1, $required());
    }
}
