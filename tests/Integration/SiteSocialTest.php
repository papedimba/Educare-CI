<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\Site\SiteService;
use Tests\TestCase;

/** Phase 9 sexies : icônes de réseaux sociaux (liens saisis plus tard) et résumé « À propos ». */
final class SiteSocialTest extends TestCase
{
    private array $dg;
    private SiteService $site;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeAntenne('SO_A');
        $this->dg = $this->makeUser('dg@so.local', ['directeur_general'], ['ALL'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $this->site = $this->client()->app->c->get(SiteService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.4.4.' . random_int(2, 250)]);
    }

    private function actor(): Actor
    {
        $ac = new AccessControl($this->db);
        return new Actor((int) $this->dg['id'], $ac->permissionsFor((int) $this->dg['id']), $ac->scopeFor((int) $this->dg['id']));
    }

    private function enable(): void
    {
        $d = $this->site->create($this->actor(), 'PAGE', 'accueil', 'Bienvenue', '', "Premier paragraphe d'accueil.\n\nSecond paragraphe qui ne doit pas apparaître.", $this->req);
        $this->site->publish($this->actor(), $d, true, $this->req);
        $this->site->saveSettings($this->actor(), true, 12, [], $this->req);
    }

    public function testIconsShowWithoutLinksThenWithLinks(): void
    {
        $this->enable();
        $b = $this->client()->get('/site')->body;
        foreach (['facebook', 'youtube', 'linkedin', 'instagram'] as $k) {
            $this->assertStringContainsString("soc soc-$k\" aria-hidden=\"true\"", $b, "$k : icône sans lien");
        }
        $this->assertStringNotContainsString('target="_blank"', $b);
        $this->site->saveSettings($this->actor(), true, 12, [], $this->req, null, ['facebook' => 'https://www.facebook.com/cespsy', 'youtube' => '', 'instagram' => 'https://instagram.com/cespsy']);
        $b = $this->client()->get('/site')->body;
        $this->assertStringContainsString('href="https://www.facebook.com/cespsy" target="_blank" rel="noopener noreferrer"', $b);
        $this->assertStringContainsString('href="https://instagram.com/cespsy"', $b);
        $this->assertStringContainsString('soc soc-youtube" aria-hidden="true"', $b);
        // vider un lien le retire
        $this->site->saveSettings($this->actor(), true, 12, [], $this->req, null, ['facebook' => '']);
        $this->assertStringNotContainsString('facebook.com/cespsy', $this->client()->get('/site')->body);
    }

    public function testOnlyHttpsLinksOnTheRightSiteAreAccepted(): void
    {
        $this->enable();
        foreach ([
            ['facebook', 'http://facebook.com/x'], ['facebook', 'https://evil.example/facebook.com'], ['facebook', 'https://facebook.com.evil.example/x'],
            ['youtube', 'javascript:alert(1)'], ['linkedin', 'https://user:pw@linkedin.com/x'], ['instagram', 'https://instagram.com/a b'],
            ['instagram', 'https://instagram.com/"onmouseover="x'], ['facebook', 'https://facebook.com/' . str_repeat('a', 200)],
        ] as [$k, $url]) {
            try {
                $this->site->saveSettings($this->actor(), true, 12, [], $this->req, null, [$k => $url]);
                $this->fail("refusé attendu : $url");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey("social_$k", $e->errors);
            }
        }
        $this->assertSame(['facebook' => '', 'youtube' => '', 'linkedin' => '', 'instagram' => ''], $this->site->socialLinks());
        // clé inconnue ignorée
        $this->site->saveSettings($this->actor(), true, 12, [], $this->req, null, ['tiktok' => 'https://tiktok.com/x', 'youtube' => 'https://youtu.be/abc']);
        $this->assertSame('https://youtu.be/abc', $this->site->socialLinks()['youtube']);
    }

    public function testSettingsScreenAndPermission(): void
    {
        $this->enable();
        $c = $this->client()->loginAs($this->dg);
        $this->assertStringContainsString('name="social[facebook]"', $c->get('/site-admin/settings')->body);
        $c->post('/site-admin/settings', ['enabled' => '1', 'retention' => '12', 'social' => ['linkedin' => 'https://www.linkedin.com/company/cespsy']]);
        $this->assertSame('https://www.linkedin.com/company/cespsy', $this->site->socialLinks()['linkedin']);
        $teacher = $this->makeUser('ens@so.local', ['enseignant'], ['SO_A'], ['mfa_enabled' => 1, 'mfa_secret' => 'x']);
        $this->assertSame(403, $this->client()->loginAs($teacher)->post('/site-admin/settings', ['social' => ['linkedin' => 'https://linkedin.com/pirate']])->status);
        $this->assertSame('https://www.linkedin.com/company/cespsy', $this->site->socialLinks()['linkedin']);
    }

    public function testAboutShowsOnlyTheFirstParagraph(): void
    {
        $this->enable();
        $b = $this->client()->get('/site')->body;
        $this->assertStringContainsString('Premier paragraphe d&#039;accueil.', $b);
        $this->assertStringNotContainsString('Second paragraphe', $b);
    }

    public function testPlainExcerpt(): void
    {
        $this->assertSame('', plain_excerpt(''));
        $this->assertSame('Un titre', plain_excerpt("## Titre ignoré\n\nUn [titre](/site/pages/a)"));
        $this->assertSame('a b', plain_excerpt("- a\nb"));
        $long = plain_excerpt(str_repeat('mot ', 100), 50);
        $this->assertLessThanOrEqual(51, mb_strlen($long));
        $this->assertStringEndsWith('…', $long);
        $this->assertSame('', plain_excerpt('![image](/site/media/00000000-0000-4000-8000-000000000000)'));
        $this->assertSame('&lt;b&gt;gras&lt;/b&gt;', e(plain_excerpt('<b>gras</b>'))); // toujours échappé à l'affichage
    }
}
