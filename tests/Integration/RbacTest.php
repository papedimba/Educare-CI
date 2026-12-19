<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\TestCase;

final class RbacTest extends TestCase
{
    public function testAnonymousIsRedirectedToLogin(): void
    {
        $c = $this->client();
        foreach (['/', '/admin/users', '/admin/antennes', '/admin/roles', '/admin/audit', '/admin/ref/rooms'] as $p) {
            $this->assertSame('/login', $c->get($p)->headers['Location'] ?? null, $p);
        }
    }

    public function testPermissionIsEnforcedServerSideOnEveryAdminRoute(): void
    {
        $u = $this->makeUser('basic@test.local', ['secretaire'], ['SIEGE']); // dashboard.view seulement
        $c = $this->client()->loginAs($u);
        $this->assertSame(200, $c->get('/')->status);
        foreach (['/admin/users', '/admin/users/new', '/admin/antennes', '/admin/antennes/new', '/admin/roles', '/admin/audit',
                  '/admin/ref/rooms', '/admin/ref/rooms/new'] as $p) {
            $this->assertSame(403, $c->get($p)->status, "GET $p");
        }
        foreach (['/admin/users', '/admin/antennes', '/admin/roles', '/admin/ref/rooms'] as $p) {
            $this->assertSame(403, $c->post($p, ['x' => 'y'])->status, "POST $p");
        }
    }

    public function testNavigationHidesWhatTheUserCannotDo(): void
    {
        $basic = $this->client()->loginAs($this->makeUser('nav1@test.local', ['secretaire'], ['SIEGE']))->get('/');
        $this->assertStringNotContainsString('/admin/users', $basic->body);
        $su = $this->client()->loginAs($this->makeUser('nav2@test.local', ['super_admin'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']))->get('/');
        $this->assertStringContainsString('/admin/users', $su->body);
    }

    public function testExpiredRoleAssignmentLosesPermissions(): void
    {
        $u = $this->makeUser('exp@test.local', ['administrateur'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        $this->assertSame(200, $c->get('/admin/users')->status);
        $this->db->execute('UPDATE user_roles SET valid_to = ? WHERE user_id = ?', [gmdate('Y-m-d H:i:s', time() - 60), $u['id']]);
        $this->assertSame(403, $this->client()->loginAs($u)->get('/admin/users')->status);
    }

    public function testSuperAdminRoleCannotBeModified(): void
    {
        $u = $this->makeUser('sa@test.local', ['super_admin'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $c = $this->client()->loginAs($u);
        $r = $c->post('/admin/roles/' . $this->roleUuid('super_admin'), ['permissions' => ['dashboard.view']]);
        $this->assertSame(403, $r->status);
    }

    public function testRoleEditingCannotGrantPermissionsOneDoesNotHave(): void
    {
        // Administrateur : peut avoir admin.roles.* si la direction le décide ; ici on lui donne uniquement update
        $this->db->execute("INSERT INTO role_permissions (role_id, permission_id) SELECT r.id, p.id FROM roles r, permissions p WHERE r.code='secretaire' AND p.code IN ('admin.roles.view','admin.roles.update')");
        $u = $this->makeUser('rolemgr@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        $target = \App\Core\Uuid::v4();
        $this->db->execute("INSERT INTO roles (uuid, code, label, user_type, is_system, requires_mfa, created_at, updated_at) VALUES (?, 'role_test_vide', 'Rôle de test', 'STAFF', 0, 0, UTC_TIMESTAMP(), UTC_TIMESTAMP())", [$target]);
        $r = $c->post("/admin/roles/$target", ['permissions' => ['dashboard.view', 'audit.logs.view']]);
        $this->assertSame(403, $r->status, 'ne peut pas accorder audit.logs.view qu\'il ne détient pas');
        $this->assertSame(302, $c->post("/admin/roles/$target", ['permissions' => ['dashboard.view']])->status);
    }
}
