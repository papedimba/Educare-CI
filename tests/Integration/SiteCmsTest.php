<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\Site\SiteCmsService;
use App\Services\Site\SiteService;
use Tests\TestCase;

/** Phase 9 : CMS du site public (pages libres, menu éditable, rendu du texte). Données fictives. */
final class SiteCmsTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $dg;
    private array $assist;
    private array $teacher;
    private SiteService $site;
    private SiteCmsService $cms;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('CM_A');
        $this->dg = $this->makeUser('dg@cm.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->assist = $this->makeUser('assist@cm.local', ['assistant_direction'], ['CM_A'], self::MFA);
        $this->teacher = $this->makeUser('ens@cm.local', ['enseignant'], ['CM_A'], self::MFA);
        $c = $this->client()->app->c;
        $this->site = $c->get(SiteService::class);
        $this->cms = $c->get(SiteCmsService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.2.2.' . random_int(2, 250)]);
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

    /** Page libre créée par l'assistante, texte publié par le directeur général. */
    private function livePage(string $label = 'Tarifs 2026', string $slug = '', string $body = "## Nos tarifs\n- Inscription : à communiquer\n\nVoir [la préinscription](/site/formulaires/preinscription)."): string
    {
        $uuid = $this->cms->createPage($this->actor($this->assist), $label, $slug, 'transport', 'Ce que coûte l\'accompagnement.', false, $this->req);
        $slug = (string) $this->db->value('SELECT slug FROM site_pages WHERE uuid = ?', [$uuid]);
        $d = $this->site->create($this->actor($this->assist), 'PAGE', $slug, $label, '', $body, $this->req);
        $this->site->publish($this->actor($this->dg), $d, $this->req);
        return $slug;
    }

    private function enable(): void
    {
        $this->site->saveSettings($this->actor($this->dg), true, 12, [], $this->req);
    }

    private function menuIds(): array
    {
        return array_map(static fn (array $r): string => $r['kind'] . ':' . ($r['target'] ?? $r['label']), $this->db->all('SELECT kind, target, label FROM site_menu_items ORDER BY parent_id IS NOT NULL, position, id'));
    }

    public function testFooterLinksToLegalPagesOnlyOnceTheyArePublished(): void
    {
        $this->livePage('Tarifs 2026');
        $this->enable();
        $c = $this->client();
        $before = $c->get('/site')->body;
        $this->assertStringNotContainsString('footer-legal', $before);
        $this->assertSame('mentions-legales', $this->livePage('Mentions légales', '', 'Éditeur : à compléter.'));
        $this->assertSame('politique-de-confidentialite', $this->livePage('Politique de confidentialité', '', 'Données collectées : à compléter.'));
        foreach (['/site', '/site/actualites', '/site/formulaires/contact'] as $path) {
            $body = $c->get($path)->body;
            $this->assertStringContainsString('<a href="/site/pages/mentions-legales">Mentions légales</a>', $body, $path);
            $this->assertStringContainsString('<a href="/site/pages/politique-de-confidentialite">Politique de confidentialité</a>', $body, $path);
        }
        $this->assertSame(200, $c->get('/site/pages/mentions-legales')->status);
    }

    public function testMigrationSeedsTheExistingSiteStructure(): void
    {
        $this->assertSame(['accueil', 'admission', 'contact', 'presentation', 'programmes'], array_column($this->db->all('SELECT slug FROM site_pages WHERE is_system = 1 ORDER BY slug'), 'slug'));
        $this->assertSame(['SYSTEM:home', 'PAGE:presentation', 'PAGE:programmes', 'PAGE:admission', 'SYSTEM:news', 'SYSTEM:antennes', 'SYSTEM:contact'], $this->menuIds());
    }

    public function testCreatingAPageNeedsEditRightsAndAValidAddress(): void
    {
        $this->fails(fn () => $this->cms->createPage($this->actor($this->teacher), 'Tarifs', '', '', '', false, $this->req), HttpException::class);
        $uuid = $this->cms->createPage($this->actor($this->assist), 'Questions fréquentes', '', 'accompagnement', 'Vos questions.', false, $this->req);
        $this->assertSame('questions-frequentes', $this->db->value('SELECT slug FROM site_pages WHERE uuid = ?', [$uuid]), 'adresse tirée du titre, sans accent');
        foreach (['Majuscule', 'avec espace', 'accentué-é', '-debut', 'fin-', 'a--b', '../etc', 'x/y', str_repeat('a', 61)] as $bad) {
            $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'Autre page', $bad, '', '', false, $this->req));
        }
        $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'Doublon', 'questions-frequentes', '', '', false, $this->req));
        $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'Doublon du socle', 'admission', '', '', false, $this->req));
        $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'Photo', '', 'logo-externe', '', false, $this->req)); // hors bibliothèque
        $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'x', '', '', '', false, $this->req)); // titre trop court
        $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'Intro', '', '', str_repeat('a', 201), false, $this->req));
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'site.page_created'"));
    }

    public function testNewPageIsInvisibleUntilItsTextIsPublished(): void
    {
        $slug = $this->livePage('Tarifs 2026');
        $this->assertSame('tarifs-2026', $slug);
        $this->enable();
        $this->assertSame(200, $this->client()->get('/site/pages/tarifs-2026')->status);
        // une page sans texte publié n'existe pas pour les visiteurs
        $this->cms->createPage($this->actor($this->assist), 'Brouillon seul', '', '', '', false, $this->req);
        $this->assertSame(404, $this->client()->get('/site/pages/brouillon-seul')->status);
        $this->assertSame(404, $this->client()->get('/site/pages/n-existe-pas')->status);
        // la page d'accueil n'est pas une page « /site/pages/… »
        $this->assertSame(404, $this->client()->get('/site/pages/accueil')->status);
        // l'auteur publie son propre texte immédiatement, y compris sur une page libre
        $this->site->createAndMaybePublish($this->actor($this->dg), 'PAGE', 'brouillon-seul', 'Texte', '', 'Un texte suffisamment long.', $this->req, '', true);
        $this->assertSame(200, $this->client()->get('/site/pages/brouillon-seul')->status);
        // on ne rédige pas pour une page qui n'existe pas
        $this->fails(fn () => $this->site->create($this->actor($this->assist), 'PAGE', 'inconnue', 'Titre', '', 'Un texte suffisamment long.', $this->req));
    }

    public function testPageRendersChosenPhotoIntroAndSafeFormatting(): void
    {
        $slug = $this->livePage('Tarifs 2026', '', "## Nos tarifs\n- Inscription : <b>à communiquer</b>\n- Mensualité\n\n1. Premier\n2. Second\n\nLe [formulaire](/site/formulaires/preinscription), [dehors](https://exemple.test), [js](javascript:alert(1)) et <script>alert('x')</script>.");
        $this->enable();
        $b = $this->client()->get("/site/pages/$slug")->body;
        $this->assertStringContainsString('<h2 class="h4 fw-bold">Nos tarifs</h2>', $b);
        $this->assertStringContainsString('<ul><li>Inscription : &lt;b&gt;à communiquer&lt;/b&gt;</li><li>Mensualité</li></ul>', $b);
        $this->assertStringContainsString('<ol><li>Premier</li><li>Second</li></ol>', $b);
        $this->assertStringContainsString('<a href="/site/formulaires/preinscription">formulaire</a>', $b);
        $this->assertStringNotContainsString('href="https://exemple.test"', $b, 'aucun lien extérieur');
        $this->assertStringNotContainsString('href="javascript:', $b);
        $this->assertStringNotContainsString('<script>alert', $b);
        $this->assertStringContainsString('/site/photo/transport', $b, 'photo choisie dans la bibliothèque');
        $this->assertStringContainsString('Ce que coûte l&#039;accompagnement.', $b);
        $this->assertStringNotContainsString('style=', $b);
        $this->assertFileExists(dirname(__DIR__, 2) . '/public/assets/img/site/transport.jpg');
        foreach (array_keys(SiteCmsService::PHOTOS) as $k) {
            $this->assertFileExists(dirname(__DIR__, 2) . "/public/assets/img/site/$k.jpg", $k);
        }
    }

    public function testRichTextHelper(): void
    {
        $this->assertSame('<div class="rich-text"></div>', rich_text(''));
        $img = '![Une photo](/site/media/0d0b7cff-e54b-4073-9dcb-84ccfef109d8)';
        $this->assertStringContainsString('class="rich-figure rich-petite"', rich_text($img . '{petite}'));
        $this->assertStringContainsString('class="rich-figure"', rich_text($img));
        $this->assertStringNotContainsString('<figure', rich_text($img . '{x" onload="y}'));
        $this->assertSame('Suite du texte.', plain_excerpt($img . "{moyenne}\n\nSuite du texte."));
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', rich_text('<img src=x onerror=alert(1)>'));
        $this->assertStringNotContainsString('<a ', rich_text('[x](//evil.test) [y](/site/../admin) [z](/site/a?b=1) [w](/administration)'));
        $this->assertStringContainsString('<a href="/site/pages/a-b">x</a>', rich_text('[x](/site/pages/a-b)'));
        $this->assertStringContainsString('<p>ligne 1<br>ligne 2</p>', rich_text("ligne 1\nligne 2"));
        $this->assertStringContainsString('<h3 class="h5 fw-semibold">Sous</h3>', rich_text('### Sous'));
        $this->assertStringContainsString('<p>#pas un titre</p>', rich_text('#pas un titre'));
        $this->assertStringContainsString('&quot;', rich_text('a "b"'));
    }

    public function testMenuShowsOnlyPublishedPagesAndFollowsOrderGroupsAndVisibility(): void
    {
        $dg = $this->actor($this->dg);
        $slug = $this->livePage('Tarifs 2026');
        $this->enable();
        $this->assertStringNotContainsString('Tarifs 2026</a>', $this->client()->get('/site')->body, 'pas dans le menu tant qu\'elle n\'y est pas ajoutée');
        $item = $this->cms->addItem($dg, 'PAGE', $slug, 'Tarifs', '', $this->req);
        $this->assertStringContainsString('>Tarifs</a>', $this->client()->get('/site')->body);
        // masquer
        $this->cms->updateItem($dg, $item, 'Tarifs', false, '', $this->req);
        $this->assertStringNotContainsString('>Tarifs</a>', $this->client()->get('/site')->body);
        $this->cms->updateItem($dg, $item, 'Tarifs', true, '', $this->req);
        // rubrique avec sous-entrée
        $g = $this->cms->addItem($dg, 'GROUP', '', 'Ressources', '', $this->req);
        $this->assertStringNotContainsString('Ressources', $this->client()->get('/site')->body, 'rubrique vide : cachée');
        $this->cms->updateItem($dg, $item, 'Tarifs', true, $g, $this->req);
        $b = $this->client()->get('/site')->body;
        $this->assertStringContainsString('dropdown-toggle', $b);
        $this->assertMatchesRegularExpression('#dropdown-toggle[^>]*>Ressources</a>\s*<ul class="dropdown-menu">\s*<li><a class="dropdown-item" href="/site/pages/tarifs-2026">Tarifs</a>#', $b);
        // une rubrique ne se range pas dans une rubrique ; un parent doit être une rubrique
        $g2 = $this->cms->addItem($dg, 'GROUP', '', 'Autre', '', $this->req);
        $this->fails(fn () => $this->cms->updateItem($dg, $g2, 'Autre', true, $g, $this->req));
        $this->fails(fn () => $this->cms->addItem($dg, 'GROUP', '', 'Sous', $g, $this->req));
        $this->fails(fn () => $this->cms->addItem($dg, 'SYSTEM', 'contact', 'Contact bis', $item, $this->req)); // parent = entrée de page
        // doublons, cibles inconnues
        $this->fails(fn () => $this->cms->addItem($dg, 'PAGE', $slug, 'Tarifs encore', '', $this->req));
        $this->fails(fn () => $this->cms->addItem($dg, 'PAGE', 'accueil', 'Accueil', '', $this->req));
        $this->fails(fn () => $this->cms->addItem($dg, 'PAGE', 'inconnue', 'X', '', $this->req));
        $this->fails(fn () => $this->cms->addItem($dg, 'SYSTEM', '/admin', 'X', '', $this->req));
        $this->fails(fn () => $this->cms->addItem($dg, 'LINK', 'https://exemple.test', 'X', '', $this->req));
        // dépublier la page la retire du menu public sans toucher à la structure
        $live = (string) $this->db->value("SELECT uuid FROM site_content WHERE kind = 'PAGE' AND slug = ? AND status = 'PUBLIE'", [$slug]);
        $this->site->archive($dg, $live, $this->req);
        $this->assertStringNotContainsString('Ressources', $this->client()->get('/site')->body);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM site_menu_items WHERE target = ?", [$slug]));
    }

    public function testMovingKeepsAConsistentOrder(): void
    {
        $dg = $this->actor($this->dg);
        $first = (string) $this->db->value("SELECT uuid FROM site_menu_items WHERE target = 'home'");
        $last = (string) $this->db->value("SELECT uuid FROM site_menu_items WHERE target = 'contact'");
        $this->cms->moveItem($dg, $first, 'up', $this->req); // déjà en tête : sans effet
        $this->assertSame('SYSTEM:home', $this->menuIds()[0]);
        $this->cms->moveItem($dg, $first, 'down', $this->req);
        $this->assertSame(['PAGE:presentation', 'SYSTEM:home'], array_slice($this->menuIds(), 0, 2));
        $this->cms->moveItem($dg, $last, 'down', $this->req); // déjà en queue
        $this->cms->moveItem($dg, $last, 'up', $this->req);
        $ids = $this->menuIds();
        $this->assertSame('SYSTEM:contact', $ids[5]);
        $positions = array_map('intval', array_column($this->db->all('SELECT position FROM site_menu_items WHERE parent_id IS NULL ORDER BY position'), 'position'));
        $this->assertSame(range(1, 7), $positions, 'positions renumérotées, sans doublon');
        $this->fails(fn () => $this->cms->moveItem($dg, $first, 'sideways', $this->req));
    }

    public function testDeletingAGroupRemovesItsEntriesButNeverThePages(): void
    {
        $dg = $this->actor($this->dg);
        $g = $this->cms->addItem($dg, 'GROUP', '', 'Services', '', $this->req);
        $this->cms->addItem($dg, 'SYSTEM', 'preinscription', 'Préinscrire', $g, $this->req);
        $this->cms->addItem($dg, 'SYSTEM', 'rendez-vous', 'RDV', $g, $this->req);
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM site_menu_items WHERE parent_id IS NOT NULL'));
        $pages = (int) $this->db->value('SELECT COUNT(*) FROM site_pages');
        $this->cms->deleteItem($dg, $g, $this->req);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM site_menu_items WHERE parent_id IS NOT NULL'));
        $this->assertSame($pages, (int) $this->db->value('SELECT COUNT(*) FROM site_pages'));
        $presentation = (string) $this->db->value("SELECT uuid FROM site_menu_items WHERE target = 'presentation'");
        $this->cms->deleteItem($dg, $presentation, $this->req);
        $this->assertNotNull($this->cms->pageInfo('presentation'), 'retirer du menu ne supprime pas la page');
    }

    public function testRetiringAPage(): void
    {
        $dg = $this->actor($this->dg);
        $slug = $this->livePage('Tarifs 2026');
        $this->cms->addItem($dg, 'PAGE', $slug, 'Tarifs', '', $this->req);
        $this->enable();
        $uuid = (string) $this->db->value('SELECT uuid FROM site_pages WHERE slug = ?', [$slug]);
        $this->fails(fn () => $this->cms->retirePage($dg, $uuid, $this->req)); // encore publiée
        $this->fails(fn () => $this->cms->retirePage($dg, (string) $this->db->value("SELECT uuid FROM site_pages WHERE slug = 'admission'"), $this->req)); // socle
        $this->fails(fn () => $this->cms->retirePage($this->actor($this->assist), $uuid, $this->req), HttpException::class); // site.manage requis
        $this->site->archive($dg, (string) $this->db->value("SELECT uuid FROM site_content WHERE slug = ? AND status = 'PUBLIE'", [$slug]), $this->req);
        $this->cms->retirePage($dg, $uuid, $this->req);
        $this->assertNull($this->cms->pageInfo($slug));
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM site_menu_items WHERE target = ?', [$slug]), 'sort du menu');
        $this->assertArrayNotHasKey($slug, $this->cms->labels());
        $this->assertSame(404, $this->client()->get("/site/pages/$slug")->status);
        // l'adresse reste réservée ; on ne rédige plus de nouvelle version
        $this->fails(fn () => $this->cms->createPage($this->actor($this->assist), 'Tarifs 2026', '', '', '', false, $this->req));
        $old = (string) $this->db->value("SELECT uuid FROM site_content WHERE slug = ? ORDER BY id DESC LIMIT 1", [$slug]);
        $this->fails(fn () => $this->site->newVersion($this->actor($this->assist), $old, $this->req));
        $this->fails(fn () => $this->site->create($this->actor($this->assist), 'PAGE', $slug, 'Titre', '', 'Un texte suffisamment long.', $this->req));
    }

    public function testCreatingAPageCanAddItToTheMenuOnlyWithManageRight(): void
    {
        $this->cms->createPage($this->actor($this->assist), 'Équipe', '', '', '', true, $this->req); // assistante : pas site.manage
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM site_menu_items WHERE target = 'equipe'"));
        $this->cms->createPage($this->actor($this->dg), 'Partenaires', '', '', '', true, $this->req);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM site_menu_items WHERE target = 'partenaires'"));
    }

    public function testMenuEditingNeedsManageRightOverHttpToo(): void
    {
        $uuid = (string) $this->db->value("SELECT uuid FROM site_menu_items WHERE target = 'news'");
        foreach ([['GET', '/site-admin/menu'], ['POST', '/site-admin/menu'], ['POST', "/site-admin/menu/$uuid"], ['POST', "/site-admin/menu/$uuid/move"], ['POST', "/site-admin/menu/$uuid/delete"]] as [$m, $p]) {
            foreach ([$this->assist, $this->teacher] as $u) {
                $c = $this->client()->loginAs($u);
                $res = $m === 'GET' ? $c->get($p) : $c->post($p, ['label' => 'x', 'direction' => 'up', 'kind' => 'GROUP']);
                $this->assertSame(403, $res->status, "$m $p");
            }
        }
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM site_menu_items WHERE target = 'news'"));
        $this->assertSame(200, $this->client()->loginAs($this->dg)->get('/site-admin/menu')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get('/site-admin/pages')->status);
        $this->assertSame(200, $this->client()->loginAs($this->assist)->get('/site-admin/pages')->status);
        $this->assertSame(403, $this->client()->loginAs($this->assist)->post('/site-admin/pages/' . $this->db->value("SELECT uuid FROM site_pages WHERE slug = 'admission'") . '/retire')->status);
        $this->assertSame(302, $this->client()->post('/site-admin/pages', ['label' => 'Sans session'])->status ?? 302);
        // sans jeton CSRF : refusé
        $res = $this->client()->loginAs($this->dg)->post('/site-admin/menu', ['kind' => 'GROUP', 'label' => 'Sans jeton'], false);
        $this->assertContains($res->status, [403, 419]);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM site_menu_items WHERE label = 'Sans jeton'"));
    }

    public function testAdminScreensAndFullHttpFlow(): void
    {
        $c = $this->client()->loginAs($this->dg);
        $res = $c->post('/site-admin/pages', ['label' => 'Nos partenaires', 'slug' => '', 'photo' => 'communaute', 'intro' => 'Ils nous soutiennent.', 'menu' => '1']);
        $this->assertSame(302, $res->status);
        $this->assertStringStartsWith('/site-admin/pages/', (string) ($res->headers['Location'] ?? ''));
        $pages = $c->get('/site-admin/pages');
        $this->assertSame(200, $pages->status);
        $this->assertStringContainsString('nos-partenaires', $pages->body);
        $this->assertStringContainsString('Non publiée', $pages->body);
        $this->assertSame(200, $c->get((string) $res->headers['Location'])->status);
        $menu = $c->get('/site-admin/menu');
        $this->assertSame(200, $menu->status);
        $this->assertStringContainsString('/site/pages/nos-partenaires', $menu->body);
        $this->assertStringNotContainsString('style=', $menu->body);
        // création d'une rubrique puis d'une entrée dans cette rubrique, par l'écran
        $c->post('/site-admin/menu', ['kind' => 'GROUP', 'label' => 'À propos']);
        $g = (string) $this->db->value("SELECT uuid FROM site_menu_items WHERE kind = 'GROUP'");
        $c->post('/site-admin/menu', ['kind' => 'SYSTEM', 'system' => 'antennes' === 'x' ? '' : 'rendez-vous', 'label' => 'Rendez-vous', 'parent' => $g]);
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM site_menu_items WHERE parent_id IS NOT NULL'));
    }

    public function testNumberedItemsSeparatedByBlankLinesKeepTheirNumbers(): void
    {
        $html = rich_text("1. un\n\n2. deux\n\n3. trois");
        $this->assertStringContainsString('<ol start="2"><li>deux</li></ol>', $html);
        $this->assertStringContainsString('<ol start="3"><li>trois</li></ol>', $html);
        $this->assertStringNotContainsString('<ol start="1"', $html);
    }

    public function testStarterInstallsPublishedPagesMenuAndNews(): void
    {
        $starter = $this->client()->app->c->get(\App\Services\Site\SiteStarterService::class);
        $this->fails(fn () => $starter->install($this->actor($this->teacher), true, $this->req), HttpException::class);
        $this->fails(fn () => $starter->install($this->actor($this->assist), true, $this->req), HttpException::class); // pas site.publish/site.manage
        $r = $starter->install($this->actor($this->dg), true, $this->req);
        $this->assertGreaterThan(15, $r['pages']);
        $this->assertSame(1, $r['news']);
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM site_content WHERE status = 'BROUILLON'"));
        // chaque page du menu type est publiée et le menu public est organisé en rubriques
        $menu = $this->cms->publicMenu($this->site->liveSlugs(), false);
        $labels = array_column($menu, 'label');
        $this->assertSame(['Accueil', 'Le CESPSY', 'Nos services', 'Admission', 'Actualités', 'Contact'], $labels);
        $this->assertGreaterThan(8, count($menu[2]['children']));
        $this->enable();
        foreach (['/site', '/site/pages/presentation', '/site/pages/formation-aesh', '/site/pages/admission', '/site/pages/contact', '/site/actualites'] as $url) {
            $this->assertSame(200, $this->client()->get($url)->status, $url);
        }
        // aucun repère à confirmer ni coordonnée inventée dans les textes publiés
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM site_content WHERE body LIKE '%CONFIRMER%'"));
        // le bandeau de l'accueil mène à la page de chaque service
        $home = $this->client()->get('/site')->body;
        foreach (['scolarisation-adaptee', 'suivi-psychologique', 'orthophonie', 'psychomotricite', 'ergotherapie', 'accompagnement-des-familles'] as $slug) {
            $this->assertStringContainsString('href="/site/pages/' . $slug . '"', $home);
            $this->assertSame(200, $this->client()->get("/site/pages/$slug")->status, $slug);
        }
        // carrousel réglable : durée, effet, et suppression (0 actualité) sans retirer la liste du bas
        $this->assertStringContainsString('data-interval="7"', $home);
        $save = fn (array $c) => $this->site->saveSettings($this->actor($this->dg), true, 12, [], $this->req, null, null, null, $c);
        $this->fails(fn () => $save(['interval' => '1']), ValidationException::class);
        $save(['interval' => '12', 'news' => '5', 'autoplay' => '1']);
        $tuned = $this->client()->get('/site')->body;
        $this->assertStringContainsString('data-interval="12"', $tuned);
        $this->assertStringNotContainsString('carousel-fade', $tuned);
        $this->assertStringNotContainsString('data-bs-slide="next"', $tuned);
        $save(['news' => '0']);
        $off = $this->client()->get('/site')->body;
        $this->assertStringNotContainsString('slide-news', $off);
        $this->assertStringContainsString('class="news-card"', $off);
        // première diapositive modifiable
        $hero = fn (array $h) => $this->site->saveSettings($this->actor($this->dg), true, 12, [], $this->req, null, null, ['hero' => $h + ['title' => 'Bienvenue dans notre centre', 'photo' => 'loisirs', 'btn1_label' => 'Voir', 'btn1_link' => '/site/pages/admission', 'quote' => 'Ensemble']]);
        $this->fails(fn () => $hero(['btn1_link' => 'https://exemple.test']), ValidationException::class);
        $this->fails(fn () => $hero(['title' => '']), ValidationException::class);
        $hero([]);
        $new = $this->client()->get('/site')->body;
        foreach (['Bienvenue dans <em>notre centre</em>', 'src="/site/photo/loisirs"', 'href="/site/pages/admission">Voir'] as $needle) {
            $this->assertStringContainsString($needle, $new);
        }
        $this->assertStringNotContainsString('btn-light btn-pill', substr($new, (int) strpos($new, 'site-hero-home'), 900), 'second bouton vide : masqué');
        $this->assertStringNotContainsString('<em>plein potentiel</em>', $new);
        // idempotent : rien n'est écrasé ni dupliqué
        $again = $starter->install($this->actor($this->dg), false, $this->req);
        $this->assertSame(0, $again['pages']);
        $this->assertSame(0, $again['news']);
        $this->assertSame(1, (int) $this->db->value("SELECT COUNT(*) FROM site_content WHERE kind = 'NEWS'"));
    }

    public function testRichTextSupportsBoldAndItalicButNeverRawHtml(): void
    {
        $html = rich_text("Un **gras**, un *italique* et <b>du html</b>.\n\n- point **clé**");
        $this->assertStringContainsString('<strong>gras</strong>', $html);
        $this->assertStringContainsString('<em>italique</em>', $html);
        $this->assertStringContainsString('&lt;b&gt;du html&lt;/b&gt;', $html);
        $this->assertStringContainsString('<li>point <strong>clé</strong></li>', $html);
        $this->assertSame('Un gras et un italique.', plain_excerpt('Un **gras** et un *italique*.'));
    }

    public function testAdminScreensLoadEditorAndStarterIsRestricted(): void
    {
        $dg = $this->client()->loginAs($this->dg);
        foreach (['/site-admin', '/site-admin/pages'] as $url) {
            $res = $dg->get($url);
            $this->assertSame(200, $res->status, $url);
            $this->assertStringContainsString('data-wysiwyg', $res->body);
            $this->assertStringContainsString('/assets/js/editor.js', $res->body);
            $this->assertStringNotContainsString('<script>', $res->body, 'pas de script en ligne (CSP)');
        }
        $this->assertStringContainsString('/site-admin/starter', $dg->get('/site-admin/pages')->body);
        $this->assertSame(403, $this->client()->loginAs($this->assist)->post('/site-admin/starter')->status); // site.manage requis
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->post('/site-admin/starter')->status);
    }

    public function testContactMapAppearsOnlyWithValidGpsPosition(): void
    {
        $dg = $this->actor($this->dg);
        $this->site->createAndMaybePublish($dg, 'PAGE', 'accueil', 'Accueil', '', 'Texte de la page d\'accueil.', $this->req, '', true);
        $this->site->saveSettings($dg, true, 12, [], $this->req);
        $this->assertStringNotContainsString('openstreetmap', $this->client()->get('/site/formulaires/contact')->body);
        $this->fails(fn () => $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['gps' => '95.0, 0"><script>']));
        $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['gps' => '5.5, -4.25']);
        $html = $this->client()->get('/site/formulaires/contact')->body;
        $this->assertStringContainsString('openstreetmap.org/export/embed.html?bbox=-4.256000', $html);
        $this->assertStringNotContainsString('openstreetmap', $this->client()->get('/site/formulaires/rendez-vous')->body);
        $home = $this->client()->get('/site')->body;
        $this->assertGreaterThan(strpos($home, 'Rejoignez la communauté'), strpos($home, 'openstreetmap.org/export'));
    }

    public function testAboutSectionAndFiguresTitleAreEditable(): void
    {
        $dg = $this->actor($this->dg);
        $this->site->createAndMaybePublish($dg, 'PAGE', 'accueil', 'Accueil', '', 'Texte de la page d\'accueil.', $this->req, '', true);
        $empty = ['title' => '', 'text' => ''];
        $id = ['about' => ['title' => 'Qui sommes <nous>', 'photo' => 'internat', 'mission' => [['title' => 'Notre but', 'text' => 'Aider'], $empty, $empty]], 'figures_title' => ['Notre centre', 'en bref']];
        $this->fails(fn () => $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['about' => ['photo' => '../etc'] + $id['about']]));
        $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, $id);
        $html = $this->client()->get('/site')->body;
        foreach (['Qui sommes <span class="text-orange-dark">&lt;nous&gt;', '/site/photo/internat', 'Notre but', 'Notre centre', 'en bref'] as $want) {
            $this->assertStringContainsString($want, $html);
        }
        $this->assertStringNotContainsString('Notre vision', $html);
        $form = $this->client()->loginAs($this->dg)->get('/site-admin/settings');
        $this->assertSame(200, $form->status);
        $this->assertStringContainsString('identity[about][photo]', $form->body);
    }

    public function testIdentityIsEditableInSettingsAndHiddenWhenEmpty(): void
    {
        $dg = $this->actor($this->dg);
        $this->site->createAndMaybePublish($dg, 'PAGE', 'accueil', 'Accueil', '', 'Texte de la page d\'accueil.', $this->req, '', true);
        $id = ['address' => '12 rue Fictive, Abidjan', 'phone' => '+225 01 02 03 04 05', 'email' => 'info@exemple.test',
            'figures' => [['num' => '123', 'label' => 'Enfants suivis'], ['num' => '', 'label' => ''], ['num' => '45', 'label' => 'Professionnels'], ['num' => '', 'label' => '']]];
        $this->fails(fn () => $this->site->saveSettings($this->actor($this->assist), true, 12, [], $this->req, null, null, $id), HttpException::class);
        $this->fails(fn () => $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['email' => 'pas-un-mail'] + $id));
        $this->fails(fn () => $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['phone' => '<script>'] + $id));
        $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, $id);
        $html = $this->client()->get('/site')->body;
        $this->assertStringContainsString('12 rue Fictive, Abidjan', $html);
        $this->assertStringContainsString('info@exemple.test', $html);
        $this->assertStringContainsString('Enfants suivis', $html);
        $this->assertStringNotContainsString('+225 27 22 34 56 78', $html, 'valeur provisoire remplacée');
        $this->assertStringNotContainsString('300+', $html);
        // champs vidés : rien n'est affiché
        $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['address' => '', 'phone' => '', 'email' => '', 'figures' => []] + []);
        $html = $this->client()->get('/site')->body;
        $this->assertStringNotContainsString('12 rue Fictive', $html);
        $this->assertStringContainsString('Enfants suivis', $html, 'les chiffres non transmis restent inchangés');
        $this->site->saveSettings($dg, true, 12, [], $this->req, null, null, ['figures' => [['num' => '', 'label' => ''], ['num' => '', 'label' => ''], ['num' => '', 'label' => ''], ['num' => '', 'label' => '']]]);
        $this->assertStringNotContainsString('en quelques chiffres', $this->client()->get('/site')->body);
        $this->assertSame(200, $this->client()->loginAs($this->dg)->get('/site-admin/settings')->status);
    }
}
