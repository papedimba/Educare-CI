<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Router;
use Tests\TestCase;

/** Phase 6 : audit automatisé. Chaque route est contrôlée ; toute nouvelle route doit être protégée ou explicitement listée ici. */
final class SecurityAuditTest extends TestCase
{
    private const PUBLIC = [
        'GET /login', 'POST /login', 'GET /mfa', 'POST /mfa', 'POST /logout', 'GET /password/forgot', 'POST /password/forgot',
        'GET /password/reset/{token}', 'POST /password/reset/{token}', 'GET /portal/activate/{token}', 'POST /portal/activate/{token}',
        'GET /webhooks/whatsapp', 'POST /webhooks/whatsapp', 'GET /site', 'GET /site/pages/{item}', 'GET /site/media/{item}', 'GET /site/photo/{item}', 'GET /site/actualites', 'GET /site/actualites/{item}', 'GET /site/antennes', 'GET /site/merci', 'GET /site/formulaires/{form}', 'POST /site/formulaires/{form}',
    ];
    /** Routes réservées à tout compte authentifié (libre-service) : aucune donnée d'enfant. */
    private const SELF_SERVICE = [
        'GET /', 'GET /notifications', 'POST /notifications/read', 'POST /notifications/preferences',
        'GET /mfa/setup', 'POST /mfa/setup', 'GET /security/2fa', 'POST /security/2fa', 'GET /password/change', 'POST /password/change',
    ];

    /** @return list<array{method:string,regex:string,middleware:list<string>,path:string,key:string}> */
    private function routes(): array
    {
        $router = new Router();
        (require dirname(__DIR__, 2) . '/routes/web.php')($router);
        $p = new \ReflectionProperty($router, 'routes');
        $out = [];
        foreach ($p->getValue($router) as $r) {
            $key = $r['regex'];
            $path = preg_replace('#\(\?P<uuid>[^)]*\)#', '2a1f6b1e-8c3d-4e5f-9a7b-0c1d2e3f4a5b', trim($r['regex'], '#'));
            $path = preg_replace('#\(\?P<(\w+)>[^)]*\)#', 'xtoken1', (string) $path);
            $path = str_replace(['^', '$', '\\'], '', (string) $path);
            $pat = preg_replace('#\(\?P<uuid>[^)]*\)#', '{uuid}', trim($key, '#'));
            $pat = preg_replace('#\(\?P<(\w+)>[^)]*\)#', '{$1}', (string) $pat);
            $pat = str_replace(['^', '$', '\\'], '', (string) $pat);
            $out[] = ['method' => $r['method'], 'regex' => $r['regex'], 'middleware' => $r['middleware'], 'path' => $path, 'key' => $r['method'] . ' ' . $pat];
        }
        return $out;
    }

    public function testEveryRouteIsProtectedOrExplicitlyPublic(): void
    {
        $routes = $this->routes();
        $this->assertGreaterThan(200, count($routes));
        foreach ($routes as $r) {
            if (in_array($r['key'], self::PUBLIC, true)) {
                $this->assertSame([], $r['middleware'], $r['key']);
                continue;
            }
            $this->assertNotSame([], $r['middleware'], 'route non protégée : ' . $r['key']);
            $this->assertTrue(in_array('auth', $r['middleware'], true) || in_array('portal', $r['middleware'], true), 'sans authentification : ' . $r['key']);
            if (in_array($r['key'], self::SELF_SERVICE, true) || in_array('portal', $r['middleware'], true)) {
                continue;
            }
            $perm = array_filter($r['middleware'], static fn (string $m): bool => str_starts_with($m, 'perm:'));
            $this->assertNotSame([], $perm, 'route authentifiée sans permission : ' . $r['key']);
        }
    }

    public function testAnonymousNeverGetsContent(): void
    {
        foreach ($this->routes() as $r) {
            if (in_array($r['key'], self::PUBLIC, true)) {
                continue;
            }
            $c = $this->client();
            $res = $r['method'] === 'GET' ? $c->get($r['path']) : $c->post($r['path'], ['x' => 'y']);
            $this->assertContains($res->status, [302, 401, 403, 419], $r['key'] . ' → ' . $res->status);
            if ($res->status === 302) {
                $this->assertStringContainsString('/login', (string) ($res->headers['Location'] ?? ''), $r['key']);
            }
        }
    }

    public function testAuthenticatedWithoutPermissionIsRefusedEverywhereElse(): void
    {
        $nobody = $this->makeUser('nobody@audit.local', [], [], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        foreach ($this->routes() as $r) {
            if (in_array($r['key'], self::PUBLIC, true) || in_array($r['key'], self::SELF_SERVICE, true)) {
                continue;
            }
            $c = $this->client()->loginAs($nobody);
            $res = $r['method'] === 'GET' ? $c->get($r['path']) : $c->post($r['path'], ['x' => 'y']);
            $this->assertContains($res->status, [403, 404], $r['key'] . ' → ' . $res->status);
        }
    }

    public function testParentAccountCannotReachAnyStaffRoute(): void
    {
        $parent = $this->makeUser('parent@audit.local', ['parent'], [], ['user_type' => 'GUARDIAN']);
        foreach ($this->routes() as $r) {
            $isPortal = in_array('portal', $r['middleware'], true);
            if (in_array($r['key'], self::PUBLIC, true) || $isPortal || in_array($r['key'], self::SELF_SERVICE, true)) {
                continue;
            }
            $c = $this->client()->loginAs($parent);
            $res = $r['method'] === 'GET' ? $c->get($r['path']) : $c->post($r['path'], ['x' => 'y']);
            $this->assertContains($res->status, [403, 404], 'parent → ' . $r['key'] . ' : ' . $res->status);
        }
    }

    public function testStaffAccountCannotReachPortalRoutes(): void
    {
        $dg = $this->makeUser('dg@audit.local', ['directeur_general'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        foreach ($this->routes() as $r) {
            if (!in_array('portal', $r['middleware'], true) || str_contains($r['path'], '/portal/activate/')) {
                continue;
            }
            $c = $this->client()->loginAs($dg);
            $res = $r['method'] === 'GET' ? $c->get($r['path']) : $c->post($r['path'], ['x' => 'y']);
            $this->assertContains($res->status, [403, 404], 'personnel → ' . $r['key'] . ' : ' . $res->status);
        }
    }

    public function testSecurityHeadersOnEveryKindOfResponse(): void
    {
        foreach ([$this->client()->get('/login'), $this->client()->get('/inexistant-xyz')] as $res) {
            $h = array_change_key_case($res->headers, CASE_LOWER);
            $this->assertStringContainsString("default-src 'self'", (string) ($h['content-security-policy'] ?? ''));
            $this->assertSame('nosniff', $h['x-content-type-options'] ?? '');
            $this->assertNotSame('', (string) ($h['x-frame-options'] ?? $h['content-security-policy'] ?? ''));
            $this->assertArrayHasKey('referrer-policy', $h);
        }
    }

    public function testNoInlineScriptStyleOrHandlerInViews(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/resources/views', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($f->getPathname());
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\ssrc=)/i', $src, 'script inline : ' . $f->getPathname());
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $src, 'style inline : ' . $f->getPathname());
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*["\']/i', $src, 'gestionnaire inline : ' . $f->getPathname());
            // sorties nues autorisées : compteurs de boucle, classe CSS interne et gabarit déjà rendu ; tout le reste passe par e()
            preg_match_all('/<\?=\s*\$([A-Za-z_]+)(?:\[[^\]]*\])*\s*\?>/', $src, $m);
            foreach ($m[1] as $var) {
                $this->assertContains($var, ['i', 'n', 'cls', 'content'], 'sortie non échappée $' . $var . ' : ' . $f->getPathname());
            }
        }
    }

    public function testNoRawSqlConcatenationOfRequestData(): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/app', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($f->getPathname());
            if (!str_ends_with($f->getPathname(), 'Core/Request.php')) {
                $this->assertDoesNotMatchRegularExpression('/\$_(GET|POST|REQUEST|COOKIE)\b/', $src, 'superglobale hors Request : ' . $f->getPathname());
            }
            $this->assertDoesNotMatchRegularExpression('/\b(eval|shell_exec|passthru|system|proc_open|popen)\s*\(/', $src, 'fonction dangereuse : ' . $f->getPathname());
            $this->assertDoesNotMatchRegularExpression('/\bunserialize\s*\(/', $src, 'unserialize : ' . $f->getPathname());
        }
    }
}
