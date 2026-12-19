<?php
declare(strict_types=1);

namespace Tests\Integration;

use Tests\TestCase;

final class PasswordResetTest extends TestCase
{
    private function tokenFromMail(): string
    {
        $this->assertCount(1, $this->mailer->sent);
        preg_match('#/password/reset/([0-9a-f]{64})#', $this->mailer->sent[0]['body'], $m);
        return $m[1];
    }

    public function testUnknownAddressSendsNothingAndLooksIdentical(): void
    {
        $this->makeUser('known@test.local', ['secretaire'], ['SIEGE']);
        $c1 = $this->client();
        $c2 = $this->client();
        $a = $c1->post('/password/forgot', ['email' => 'known@test.local']);
        $mailsAfterKnown = count($this->mailer->sent);
        $b = $c2->post('/password/forgot', ['email' => 'nobody@test.local']);
        $this->assertSame(1, $mailsAfterKnown);
        $this->assertCount(1, $this->mailer->sent, 'rien pour une adresse inconnue');
        $this->assertSame($a->headers, $b->headers);
        $this->assertSame($c1->session->pullFlash(), $c2->session->pullFlash());
    }

    public function testTokenIsSingleUseHashedAndPolicyApplies(): void
    {
        $u = $this->makeUser('reset@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client();
        $c->post('/password/forgot', ['email' => 'reset@test.local']);
        $token = $this->tokenFromMail();
        $this->assertNull($this->db->one('SELECT id FROM password_resets WHERE token_hash = ?', [$token]), 'jeton non stocké en clair');

        $this->assertSame(200, $c->get("/password/reset/$token")->status);
        $this->assertSame(422, $c->post("/password/reset/$token", ['new_password' => 'faible', 'new_password_confirm' => 'faible'])->status);
        $new = 'Reinitialise-Solide-Phrase-31';
        $this->assertSame('/login', $c->post("/password/reset/$token", ['new_password' => $new, 'new_password_confirm' => $new])->headers['Location']);

        // login avec le nouveau mot de passe
        $c2 = $this->client();
        $c2->post('/login', ['email' => 'reset@test.local', 'password' => $new]);
        $this->assertSame((int) $u['id'], $c2->session->get('uid'));
        // jeton déjà utilisé
        $this->assertSame('/login', $c->get("/password/reset/$token")->headers['Location']);
    }

    public function testExpiredTokenRejected(): void
    {
        $this->makeUser('exp@test.local', ['secretaire'], ['SIEGE']);
        $c = $this->client();
        $c->post('/password/forgot', ['email' => 'exp@test.local']);
        $token = $this->tokenFromMail();
        $this->db->execute('UPDATE password_resets SET expires_at = ?', [gmdate('Y-m-d H:i:s', time() - 5)]);
        $this->assertSame('/login', $c->get("/password/reset/$token")->headers['Location']);
    }
}
