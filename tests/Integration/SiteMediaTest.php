<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Env;
use App\Core\Request;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\Site\SiteCmsService;
use App\Services\Site\SiteMediaService;
use App\Services\Site\SiteService;
use Tests\TestCase;

/** Phase 9 ter : images téléversées (bandeaux et illustrations). Images fictives générées par le test. */
final class SiteMediaTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $dg;
    private array $assist;
    private array $teacher;
    private SiteMediaService $media;
    private SiteCmsService $cms;
    private SiteService $site;
    private Request $req;
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeAntenne('MD_A');
        $this->dg = $this->makeUser('dg@md.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->assist = $this->makeUser('assist@md.local', ['assistant_direction'], ['MD_A'], self::MFA);
        $this->teacher = $this->makeUser('ens@md.local', ['enseignant'], ['MD_A'], self::MFA);
        $this->dir = sys_get_temp_dir() . '/educare-media-' . bin2hex(random_bytes(4));
        Env::set('SITE_MEDIA_DIR', $this->dir); // lu par le conteneur de chaque client de test
        $c = $this->client()->app->c;
        $this->media = $c->get(SiteMediaService::class);
        $this->cms = $c->get(SiteCmsService::class);
        $this->site = $c->get(SiteService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.3.3.' . random_int(2, 250)]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        Env::set('SITE_MEDIA_DIR', '');
        parent::tearDown();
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

    /** Fichier temporaire (image générée) au format demandé. @return array{name:string,tmp_name:string,size:int,error:int} */
    private function file(string $fmt = 'png', int $w = 400, int $h = 300): array
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w, $h, (int) imagecolorallocate($im, 30, 140, 90));
        $path = tempnam(sys_get_temp_dir(), 'img');
        match ($fmt) {
            'png' => imagepng($im, $path),
            'jpg' => imagejpeg($im, $path),
            'webp' => imagewebp($im, $path),
            'gif' => imagegif($im, $path),
        };
        return ['name' => "photo.$fmt", 'tmp_name' => $path, 'size' => (int) filesize($path), 'error' => UPLOAD_ERR_OK];
    }

    private function upload(?Actor $actor = null, ?array $file = null, bool $rights = true): string
    {
        return $this->media->upload($actor ?? $this->actor($this->assist), $file ?? $this->file(), 'Façade', 'Vue de la façade du centre', $rights, $this->req);
    }

    public function testBuiltInPhotoCanBeReplacedAndRestoredAndUploadedImageEdited(): void
    {
        $dg = $this->actor($this->dg);
        $original = $this->media->slotBytes('internat');
        $this->assertNotNull($original);
        $this->assertNull($this->media->slotBytes('../../.env'));
        $this->media->replaceSlot($dg, 'internat', $this->file(), 'Nouvelle chambre', true, $this->req);
        $uuid = $this->media->replacements()['internat']['uuid'];
        $this->assertNotSame($original, $this->media->slotBytes('internat'));
        try {
            $this->media->retire($dg, $uuid, $this->req);
            $this->fail('image utilisée');
        } catch (\App\Exceptions\ValidationException) {
        }
        $this->media->update($dg, $uuid, 'Chambre', 'Chambre rénovée', $this->file('jpg', 200, 100), true, $this->req);
        $this->assertSame(['Chambre rénovée', 200], [$this->media->replacements()['internat']['alt'], (int) $this->media->find($uuid)['width']]);
        $this->media->restoreSlot($dg, 'internat', $this->req);
        $this->assertSame($original, $this->media->slotBytes('internat'));
        $this->assertNull($this->media->find($uuid));
        $page = $this->client()->loginAs($this->dg)->get('/site-admin/media');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('/site-admin/photo/accompagnement-portrait', $page->body);
    }

    public function testUploadReencodesToJpegAndStoresOutsideDocumentRoot(): void
    {
        foreach (['png', 'jpg', 'webp'] as $fmt) {
            $uuid = $this->upload(null, $this->file($fmt));
            $bytes = (string) file_get_contents($this->dir . "/$uuid.jpg");
            $this->assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes), $fmt);
            $this->assertSame($bytes, $this->media->bytes($uuid));
        }
        $this->assertDirectoryDoesNotExist(dirname(__DIR__, 2) . '/public/site_media');
        $this->assertSame(3, (int) $this->db->value('SELECT COUNT(*) FROM site_media'));
        $this->assertSame(3, (int) $this->db->value("SELECT COUNT(*) FROM audit_logs WHERE action = 'site.media_uploaded'"));
    }

    public function testLargeImagesAreScaledDownAndMetadataIsDropped(): void
    {
        $uuid = $this->upload(null, $this->file('png', 3000, 1500));
        $row = $this->db->one('SELECT width, height FROM site_media WHERE uuid = ?', [$uuid]);
        $this->assertSame([1600, 800], [(int) $row['width'], (int) $row['height']]);
        // JPEG avec commentaire et EXIF-like : le fichier servi ne contient plus ces octets
        $f = $this->file('jpg');
        $raw = (string) file_get_contents($f['tmp_name']);
        file_put_contents($f['tmp_name'], substr($raw, 0, 2) . "\xFF\xFE\x00\x0ESECRET-MARQUEUR" . substr($raw, 2));
        $uuid2 = $this->upload(null, $f);
        $this->assertStringNotContainsString('SECRET-MARQUEUR', (string) $this->media->bytes($uuid2));
    }

    public function testRefusals(): void
    {
        $a = $this->actor($this->assist);
        $this->fails(fn () => $this->upload($this->actor($this->teacher)), HttpException::class);
        $this->fails(fn () => $this->upload($a, ['name' => '', 'tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE])); // aucun fichier
        $this->fails(fn () => $this->upload($a, $this->file(), false));
        $this->fails(fn () => $this->upload($a, $this->file('gif')));
        // faux : du texte ou du PHP nommé .jpg
        $evil = tempnam(sys_get_temp_dir(), 'ev');
        file_put_contents($evil, "<?php echo 'x'; ?>");
        $this->fails(fn () => $this->upload($a, ['name' => 'a.jpg', 'tmp_name' => $evil, 'size' => 20, 'error' => UPLOAD_ERR_OK]));
        // SVG (script possible) refusé
        file_put_contents($evil, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->fails(fn () => $this->upload($a, ['name' => 'a.svg', 'tmp_name' => $evil, 'size' => 90, 'error' => UPLOAD_ERR_OK]));
        // trop volumineux
        $big = tempnam(sys_get_temp_dir(), 'bg');
        file_put_contents($big, str_repeat('A', 5242881));
        $this->fails(fn () => $this->upload($a, ['name' => 'a.jpg', 'tmp_name' => $big, 'size' => 5242881, 'error' => UPLOAD_ERR_OK]));
        // champs trop longs refusés ; la confirmation des droits reste obligatoire
        $this->fails(fn () => $this->media->upload($a, $this->file(), str_repeat('x', 121), 'description correcte', true, $this->req));
        $this->fails(fn () => $this->media->upload($a, $this->file(), 'Nom', str_repeat('x', 151), true, $this->req));
        $this->fails(fn () => $this->media->upload($a, $this->file(), '', '', false, $this->req));
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM site_media'));
        $this->assertSame([], glob($this->dir . '/*') ?: []);
        // nom et description facultatifs
        $uuid = $this->media->upload($a, $this->file(), '', '', true, $this->req);
        $this->assertSame('Image du CESPSY', $this->media->find($uuid)['alt_text']);
    }

    public function testBannerCanUseAnUploadedImage(): void
    {
        $uuid = $this->upload();
        $dg = $this->actor($this->dg);
        $page = $this->cms->createPage($this->actor($this->assist), 'Nos partenaires', '', "media:$uuid", 'Ils nous soutiennent.', false, $this->req);
        $info = $this->cms->pageInfo('nos-partenaires');
        $this->assertSame("media:$uuid", $info['banner_photo']);
        $this->assertSame('Vue de la façade du centre', $info['media_alt']);
        $this->fails(fn () => $this->cms->updatePage($this->actor($this->assist), $page, 'Nos partenaires', 'media:00000000-0000-4000-8000-000000000000', '', $this->req));
        $this->fails(fn () => $this->cms->updatePage($this->actor($this->assist), $page, 'Nos partenaires', 'media:../etc/passwd', '', $this->req));
        // publication puis rendu public
        $d = $this->site->create($this->actor($this->assist), 'PAGE', 'nos-partenaires', 'Nos partenaires', '', 'Texte des partenaires du centre.', $this->req);
        $this->site->publish($dg, $d, $this->req);
        $this->site->saveSettings($dg, true, 12, [], $this->req);
        $b = $this->client()->get('/site/pages/nos-partenaires')->body;
        $this->assertStringContainsString("/site/media/$uuid", $b);
        $this->assertStringContainsString('alt="Vue de la façade du centre"', $b);
        // utilisée : ne se retire pas
        $this->fails(fn () => $this->media->retire($dg, $uuid, $this->req));
        // changer de photo libère l'image
        $this->cms->updatePage($this->actor($this->assist), $page, 'Nos partenaires', 'batiment', '', $this->req);
        $this->media->retire($dg, $uuid, $this->req);
        $this->assertNull($this->media->bytes($uuid));
        $this->assertFileDoesNotExist($this->dir . "/$uuid.jpg");
        $this->assertSame(404, $this->client()->get("/site/media/$uuid")->status);
    }

    public function testImageInTextRendersAndIsValidated(): void
    {
        $uuid = $this->upload();
        $a = $this->actor($this->assist);
        $body = "Avant l'image.\n\n![Vue de la façade](/site/media/$uuid)\n\nAprès l'image.";
        $d = $this->site->create($a, 'NEWS', 'journee', 'Journée portes ouvertes', 'Un résumé.', $body, $this->req);
        $this->fails(fn () => $this->site->create($a, 'NEWS', 'autre', 'Autre actualité', 'Résumé.', "Texte\n\n![Image](/site/media/00000000-0000-4000-8000-000000000000)", $this->req)); // image inconnue
        $html = rich_text($body);
        $this->assertStringContainsString('<figure class="rich-figure"><img src="/site/media/' . $uuid . '" alt="Vue de la façade" loading="lazy">', $html);
        // formes non reconnues : jamais d'image externe, ni de balise
        $this->assertStringNotContainsString('<img', rich_text('![x](https://exemple.test/a.png)'));
        $this->assertStringNotContainsString('<img', rich_text('![abc](/site/media/../../etc/passwd)'));
        $this->assertStringNotContainsString('<img src="/site/media/' . $uuid . '" alt="a" ', rich_text('![a"onerror="x](/site/media/' . $uuid . ')'));
        // l'image citée par un texte non archivé ne se retire pas
        $this->fails(fn () => $this->media->retire($this->actor($this->dg), $uuid, $this->req));
        $dg = $this->actor($this->dg);
        $this->site->publish($dg, $d, $this->req);
        $this->site->saveSettings($dg, true, 12, [], $this->req);
        $this->assertStringContainsString("/site/media/$uuid", $this->client()->get('/site/actualites/' . $this->db->value('SELECT slug FROM site_content WHERE uuid = ?', [$d]))->body);
        $r = $this->client()->get("/site/media/$uuid");
        $this->assertSame(200, $r->status);
        $this->assertSame('image/jpeg', $r->headers['Content-Type'] ?? '');
        $this->assertSame('nosniff', $r->headers['X-Content-Type-Options'] ?? '');
    }

    public function testPublicRouteIsClosedWhileSiteIsOffAndRejectsBadIdentifiers(): void
    {
        $uuid = $this->upload();
        $this->assertSame(404, $this->client()->get("/site/media/$uuid")->status, 'site désactivé');
        $d = $this->site->create($this->actor($this->assist), 'PAGE', 'accueil', 'Accueil', '', 'Texte de la page d\'accueil.', $this->req);
        $this->site->publish($this->actor($this->dg), $d, $this->req);
        $this->site->saveSettings($this->actor($this->dg), true, 12, [], $this->req);
        $this->assertSame(200, $this->client()->get("/site/media/$uuid")->status);
        foreach (['abc', '..%2F..%2Fetc%2Fpasswd', strtoupper($uuid), '00000000-0000-4000-8000-000000000000'] as $bad) {
            $this->assertSame(404, $this->client()->get("/site/media/$bad")->status, $bad);
        }
    }

    public function testAdminScreensAndPermissionsOverHttp(): void
    {
        $uuid = $this->upload();
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get('/site-admin/media')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get("/site-admin/media/$uuid/file")->status);
        $c = $this->client()->loginAs($this->assist);
        $page = $c->get('/site-admin/media');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString("![Vue de la façade du centre](/site/media/$uuid)", $page->body);
        $this->assertStringNotContainsString('style=', $page->body);
        $this->assertSame(200, $c->get("/site-admin/media/$uuid/file")->status); // aperçu, même site désactivé
        $this->assertSame(403, $c->post("/site-admin/media/$uuid/retire")->status); // retrait = site.manage
        // téléversement par l'écran
        $f = $this->file();
        $res = $c->post('/site-admin/media', ['title' => 'Équipe', 'alt' => 'Photo de l\'équipe réunie', 'rights' => '1'], true, '10.0.0.1', ['file' => $f]);
        $this->assertSame(302, $res->status);
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM site_media'));
        // sans confirmation
        $c->post('/site-admin/media', ['title' => 'Autre', 'alt' => 'Description correcte'], true, '10.0.0.1', ['file' => $this->file()]);
        $this->assertSame(2, (int) $this->db->value('SELECT COUNT(*) FROM site_media'));
        $dg = $this->client()->loginAs($this->dg);
        $dg->post("/site-admin/media/$uuid/retire");
        $this->assertSame(1, (int) $this->db->value('SELECT COUNT(*) FROM site_media WHERE retired_at IS NULL'));
        // les formulaires proposent les images en vignettes, et l'envoi depuis l'ordinateur
        $left = (string) $this->db->value('SELECT uuid FROM site_media WHERE retired_at IS NULL');
        $form = $dg->get('/site-admin')->body;
        $this->assertStringContainsString('value="media:' . $left . '"', $form);
        $this->assertStringContainsString('name="cover_file"', $form);
        $res = $dg->post('/site-admin/contents', ['kind' => 'NEWS', 'title' => 'Actualité illustrée', 'summary' => 'Résumé', 'body' => 'Texte assez long.', 'cover' => '',
            'cover_alt' => 'Image de couverture', 'cover_rights' => '1', 'action' => 'draft'], true, '10.0.0.1', ['cover_file' => $this->file()]);
        $this->assertSame(302, $res->status);
        $cover = (string) $this->db->value("SELECT cover_photo FROM site_content WHERE title = 'Actualité illustrée'");
        $this->assertStringStartsWith('media:', $cover);
        $this->assertNotSame('media:' . $left, $cover);
        // modification d'un contenu de page : la photo choisie devient le bandeau de la page
        $dg->post('/site-admin/contents', ['kind' => 'PAGE:presentation', 'title' => 'Présentation', 'body' => 'Texte de présentation.', 'cover' => '', 'action' => 'publish']);
        $page = (string) $this->db->value("SELECT uuid FROM site_content WHERE slug = 'presentation'");
        $this->assertStringContainsString('Photo du bandeau de la page', $dg->get("/site-admin/contents/$page")->body);
        $dg->post("/site-admin/contents/$page", ['title' => 'Présentation', 'body' => 'Texte de présentation.', 'cover' => 'transport', 'action' => 'publish']);
        $this->assertSame('transport', $this->db->value("SELECT banner_photo FROM site_pages WHERE slug = 'presentation'"));
    }

    public function testNewsCoverUsesLibraryOrUploadedImage(): void
    {
        $a = $this->actor($this->assist);
        $dg = $this->actor($this->dg);
        $uuid = $this->upload();
        $n1 = $this->site->create($a, 'NEWS', '', 'Lancement de la formation', 'Résumé de la première actualité.', 'Texte de la première actualité.', $this->req, 'formation-aesh');
        $n2 = $this->site->create($a, 'NEWS', '', 'Visite de la façade', 'Résumé de la seconde actualité.', 'Texte de la seconde actualité.', $this->req, "media:$uuid");
        $this->fails(fn () => $this->site->create($a, 'NEWS', '', 'Image inconnue', 'Résumé.', 'Texte de l\'actualité.', $this->req, 'photo-inconnue'));
        $this->fails(fn () => $this->site->create($a, 'NEWS', '', 'Image retirée', 'Résumé.', 'Texte de l\'actualité.', $this->req, 'media:00000000-0000-4000-8000-000000000000'));
        $this->site->publish($dg, $n1, $this->req);
        $this->site->publish($dg, $n2, $this->req);
        $this->site->saveSettings($dg, true, 12, [], $this->req);
        $home = $this->client()->get('/site')->body;
        $this->assertStringContainsString('src="/site/photo/formation-aesh"', $home);
        $this->assertStringContainsString("src=\"/site/media/$uuid\"", $home);
        $this->assertStringContainsString('site-news-slide', $home);
        $this->assertStringContainsString('id="home-carousel"', $home);
        $this->assertStringContainsString('class="news-card"', $home);
        // l'image utilisée comme couverture ne se retire pas ; couverture conservée dans une nouvelle version
        $this->fails(fn () => $this->media->retire($dg, $uuid, $this->req));
        $slug = (string) $this->db->value('SELECT slug FROM site_content WHERE uuid = ?', [$n2]);
        $v = $this->site->newVersion($a, $n2, $this->req);
        $this->assertSame("media:$uuid", $this->db->value('SELECT cover_photo FROM site_content WHERE uuid = ?', [$v]));
        $this->assertStringContainsString("/site/media/$uuid", $this->client()->get("/site/actualites/$slug")->body);
        // une page (non actualité) n'a pas de couverture
        $p = $this->site->create($a, 'PAGE', 'presentation', 'Présentation', '', 'Texte de présentation.', $this->req, 'batiment');
        $this->assertNull($this->db->value('SELECT cover_photo FROM site_content WHERE uuid = ?', [$p]));
    }
}
