<?php
declare(strict_types=1);

namespace Tests\Security;

use Tests\TestCase;

final class HttpSecurityTest extends TestCase
{
    public function testSecurityHeadersOnEveryResponseKind(): void
    {
        $u = $this->makeUser('hdr@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client()->loginAs($u);
        foreach (['/', '/login', '/admin/users', '/inexistant'] as $p) {
            $r = $c->get($p);
            $h = $r->headers;
            $this->assertStringContainsString("default-src 'self'", $h['Content-Security-Policy'] ?? '', $p);
            $this->assertStringNotContainsString('unsafe-inline', $h['Content-Security-Policy'], $p);
            $this->assertStringContainsString("frame-ancestors 'none'", $h['Content-Security-Policy'], $p);
            $this->assertSame('nosniff', $h['X-Content-Type-Options'] ?? null, $p);
            $this->assertStringContainsString('no-store', $h['Cache-Control'] ?? '', $p);
            $this->assertSame('same-origin', $h['Referrer-Policy'] ?? null, $p);
        }
    }

    public function testViewsContainNoInlineScriptsOrStyles(): void
    {
        $c = $this->client();
        $body = $c->get('/login')->body;
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)/i', $body);
        $this->assertDoesNotMatchRegularExpression('/\sstyle=/i', $body);
        $this->assertDoesNotMatchRegularExpression('/\sonclick=/i', $body);
    }

    public function testStoredXssIsEscaped(): void
    {
        $dir = $this->makeUser('x@test.local', ['directeur_antenne'], ['SIEGE'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $payload = '<script>alert(1)</script>"\'><img src=x onerror=alert(2)>';
        $this->makeUser('victim@test.local', ['secretaire'], ['SIEGE'], ['display_name' => $payload]);
        $body = $this->client()->loginAs($dir)->get('/admin/users')->body;
        $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
        $this->assertStringNotContainsString('<img src=x', $body);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $body);
        // champ de recherche réfléchi
        $r = $this->client()->loginAs($dir)->get('/admin/users', ['q' => '"><script>alert(3)</script>']);
        $this->assertStringNotContainsString('<script>alert(3)</script>', $r->body);
    }

    public function testSqlInjectionAttemptsInSearchAreHarmless(): void
    {
        $dir = $this->makeUser('sqli@test.local', ['directeur_antenne'], ['SIEGE'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $c = $this->client()->loginAs($dir);
        foreach (["' OR '1'='1", "'; DROP TABLE users; --", '%', '_', "\\"] as $q) {
            $this->assertSame(200, $c->get('/admin/users', ['q' => $q])->status, $q);
        }
        $this->assertSame(200, $c->get('/admin/audit', ['action' => "x' OR 1=1 -- "])->status);
        $this->assertGreaterThan(0, (int) $this->db->value('SELECT COUNT(*) FROM users'));
        $r = $c->get('/admin/users', ['q' => '%']);
        $this->assertStringNotContainsString('hdr@test.local', $r->body, '% est littéral, pas un joker');
    }

    public function testErrorPagesDoNotLeakInternals(): void
    {
        $r = $this->client()->get('/admin/ref/../../etc/passwd');
        $this->assertSame(404, $r->status);
        $this->assertStringNotContainsString('Stack trace', $r->body);
        $this->assertStringNotContainsString('/home/user', $r->body);
    }

    public function testLoginPageDoesNotRevealWhichFieldFailed(): void
    {
        $c = $this->client();
        $c->post('/login', ['email' => 'personne@test.local', 'password' => 'x']);
        $flash = $c->session->pullFlash();
        $this->assertCount(1, $flash);
        $this->assertStringNotContainsStringIgnoringCase('introuvable', $flash[0]['message']);
        $this->assertStringNotContainsStringIgnoringCase('existe', $flash[0]['message']);
    }
}
