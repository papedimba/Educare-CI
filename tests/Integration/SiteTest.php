<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\AccessControl;
use App\Services\Actor;
use App\Services\Site\PublicRequestService;
use App\Services\Site\SiteService;
use Tests\TestCase;

/** Phase 7g : site public. Données fictives. */
final class SiteTest extends TestCase
{
    private const MFA = ['mfa_enabled' => 1, 'mfa_secret' => 'x'];
    private array $a;
    private array $b;
    private array $dg;
    private array $assist;
    private array $dirA;
    private array $dirB;
    private array $teacher;
    private SiteService $site;
    private PublicRequestService $reqs;
    private Request $req;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = $this->makeAntenne('SI_A');
        $this->b = $this->makeAntenne('SI_B');
        $this->dg = $this->makeUser('dg@si.local', ['directeur_general'], ['ALL'], self::MFA);
        $this->assist = $this->makeUser('assist@si.local', ['assistant_direction'], ['SI_A'], self::MFA);
        $this->dirA = $this->makeUser('dir.a@si.local', ['directeur_antenne'], ['SI_A'], self::MFA);
        $this->dirB = $this->makeUser('dir.b@si.local', ['directeur_antenne'], ['SI_B'], self::MFA);
        $this->teacher = $this->makeUser('ens@si.local', ['enseignant'], ['SI_A'], self::MFA);
        $this->site = $this->client()->app->c->get(SiteService::class);
        $this->reqs = $this->client()->app->c->get(PublicRequestService::class);
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.1.1.' . random_int(2, 250)]);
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

    /** Page publiée (auteur : assistant, publicateur : directeur général). */
    private function publishPage(string $slug = 'accueil', string $body = 'Bienvenue au centre fictif.'): string
    {
        $u = $this->site->create($this->actor($this->assist), 'PAGE', $slug, 'Titre ' . $slug, '', $body, $this->req);
        $this->site->publish($this->actor($this->dg), $u, $this->req);
        return $u;
    }

    private function enable(array $listed = []): void
    {
        $this->site->saveSettings($this->actor($this->dg), true, 12, $listed, $this->req);
    }

    private function form(array $over = [], string $kind = 'CONTACT', ?int $age = 30): array
    {
        $base = ['name' => 'Mme Fictive', 'phone' => '+225 01 02 03 04', 'email' => '', 'message' => 'Bonjour, je souhaite des informations.', 'consent' => '1', 'website' => '', '_t' => $this->reqs->formToken(time() - $age)];
        if ($kind === 'PREINSCRIPTION') {
            $base += ['child_first_name' => 'Enfant', 'child_birth_year' => (string) ((int) gmdate('Y') - 6), 'need' => 'EVALUATION'];
        } elseif ($kind === 'RDV') {
            $base += ['purpose' => 'VISITE', 'period' => 'MATIN', 'wished_date' => ''];
        }
        return $over + $base;
    }

    private function n(string $sql = 'SELECT COUNT(*) FROM public_requests'): int
    {
        return (int) $this->db->value($sql);
    }

    public function testUpdatingPublishedNewsReplacesItInsteadOfDuplicating(): void
    {
        $a = $this->actor($this->dg);
        $first = $this->site->createAndMaybePublish($a, 'NEWS', '', 'Titre initial', 'Résumé', 'Texte de la première version.', $this->req, '', true);
        $this->db->execute("UPDATE site_content SET published_at = '2026-01-01 10:00:00' WHERE uuid = ?", [$first]);
        $draft = $this->site->save($a, $first, 'Titre corrigé', 'Résumé', 'Texte corrigé de la seconde version.', $this->req, '', false);
        $this->assertSame($draft, $this->site->save($a, $first, 'Titre corrigé', 'Résumé', 'Texte corrigé de la seconde version.', $this->req, '', true), 'le brouillon est repris');
        $news = $this->site->liveNews();
        $this->assertCount(1, $news);
        $this->assertSame(['Titre corrigé', '2026-01-01 10:00:00'], [$news[0]['title'], $news[0]['published_at']]);
        $this->assertCount(1, $this->site->contents($a));
        $this->assertCount(2, $this->site->contents($a, true));
    }

    public function testSiteIsOffByDefault(): void
    {
        $this->assertFalse($this->site->enabled());
        foreach (['/site', '/site/actualites', '/site/antennes', '/site/merci', '/site/pages/presentation', '/site/formulaires/contact'] as $p) {
            $this->assertSame(404, $this->client()->get($p)->status, $p);
        }
        $this->assertSame(404, $this->client()->post('/site/formulaires/contact', $this->form())->status, 'POST aussi');
        $this->assertSame(0, $this->n());
    }

    public function testPublicationNeedsRightButNotASecondPerson(): void
    {
        $u = $this->site->create($this->actor($this->assist), 'PAGE', 'accueil', 'Accueil', '', 'Texte de la page d\'accueil.', $this->req);
        $this->fails(fn () => $this->site->publish($this->actor($this->assist), $u, $this->req), HttpException::class); // pas site.publish
        $this->fails(fn () => $this->site->publish($this->actor($this->teacher), $u, $this->req), HttpException::class);
        $this->site->publish($this->actor($this->dg), $u, $this->req);
        $this->assertSame('PUBLIE', $this->db->value('SELECT status FROM site_content WHERE uuid = ?', [$u]));
        $this->fails(fn () => $this->site->publish($this->actor($this->dg), $u, $this->req)); // déjà publié
        // CHECK SQL : sans marquage explicite, l'auteur ne peut pas contourner le service
        $dgOnly = $this->site->create($this->actor($this->dg), 'PAGE', 'presentation', 'Présentation', '', 'Texte de présentation.', $this->req);
        $this->expectException(\PDOException::class);
        $this->db->execute("UPDATE site_content SET status = 'PUBLIE', live_key = slug, published_by = created_by, published_at = UTC_TIMESTAMP() WHERE uuid = ?", [$dgOnly]);
    }

    public function testAuthorPublishesOwnTextInOneStepLikeAnyCms(): void
    {
        $dg = $this->actor($this->dg);
        $u = $this->site->createAndMaybePublish($dg, 'PAGE', 'presentation', 'Présentation', '', 'Texte de présentation.', $this->req, '', true);
        $this->assertSame('PUBLIE', $this->db->value('SELECT status FROM site_content WHERE uuid = ?', [$u]));
        $this->assertSame(1, (int) $this->db->value('SELECT self_published FROM site_content WHERE uuid = ?', [$u]));
        $this->assertStringContainsString('"self_published":true', (string) $this->db->value("SELECT after_json FROM audit_logs WHERE action = 'site.content_published' ORDER BY id DESC LIMIT 1"));
        // modification directe d'un contenu en ligne : nouvelle version publiée, l'ancienne archivée
        $v = $this->site->save($dg, $u, 'Présentation', '', 'Texte mis à jour.', $this->req, '', true);
        $this->assertNotSame($u, $v);
        $this->assertSame('ARCHIVE', $this->db->value('SELECT status FROM site_content WHERE uuid = ?', [$u]));
        $this->assertSame('PUBLIE', $this->db->value('SELECT status FROM site_content WHERE uuid = ?', [$v]));
        // enregistrement sans publier
        $d = $this->site->createAndMaybePublish($dg, 'PAGE', 'programmes', 'Programmes', '', 'Brouillon.', $this->req, '', false);
        $this->assertSame('BROUILLON', $this->db->value('SELECT status FROM site_content WHERE uuid = ?', [$d]));
        // un autre éditeur peut compléter le brouillon ; sans droit de publication, il ne peut pas publier
        $this->site->save($this->actor($this->assist), $d, 'Programmes', '', 'Brouillon complété.', $this->req, '', false);
        $this->fails(fn () => $this->site->save($this->actor($this->assist), $d, 'Programmes', '', 'Texte.', $this->req, '', true), HttpException::class);
    }

    public function testNewVersionReplacesLivePage(): void
    {
        $first = $this->publishPage('accueil', 'Ancien texte fictif.');
        $this->fails(fn () => $this->site->update($this->actor($this->assist), $first, 'Titre valide', '', 'Corps modifié directement', $this->req)); // publié : non modifiable
        $v2 = $this->site->newVersion($this->actor($this->dirA), $first, $this->req);
        $this->fails(fn () => $this->site->newVersion($this->actor($this->assist), $first, $this->req)); // brouillon déjà là
        $this->site->update($this->actor($this->dirA), $v2, 'Nouveau titre', '', 'Nouveau texte fictif.', $this->req);
        $this->assertSame('Ancien texte fictif.', $this->site->livePage('accueil')['body'], 'le brouillon n\'est pas public');
        $this->site->publish($this->actor($this->dg), $v2, $this->req);
        $this->assertSame('Nouveau texte fictif.', $this->site->livePage('accueil')['body']);
        $this->assertSame('ARCHIVE', $this->db->value('SELECT status FROM site_content WHERE uuid = ?', [$first]));
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM site_content WHERE slug = 'accueil' AND status = 'PUBLIE'"));
        $this->site->archive($this->actor($this->dg), $v2, $this->req);
        $this->assertNull($this->site->livePage('accueil'));
        $this->fails(fn () => $this->site->create($this->actor($this->assist), 'PAGE', 'inconnue', 'Titre', '', 'Texte assez long.', $this->req));
        $this->fails(fn () => $this->site->create($this->actor($this->assist), 'NEWS', '', 'Actu', '', 'Texte assez long.', $this->req)); // résumé requis
        $this->fails(fn () => $this->site->create($this->actor($this->teacher), 'NEWS', '', 'Actu', 'Résumé', 'Texte assez long.', $this->req), HttpException::class);
    }

    public function testEnablingAndPublicRenderingEscapesContent(): void
    {
        $this->fails(fn () => $this->site->saveSettings($this->actor($this->dg), true, 12, [], $this->req)); // rien de publié
        $this->fails(fn () => $this->site->saveSettings($this->actor($this->dirA), true, 12, [], $this->req), HttpException::class);
        $this->publishPage('accueil', "Texte avec <script>alert('x')</script> et <b>gras</b>.");
        $n = $this->site->create($this->actor($this->assist), 'NEWS', '', 'Journée portes ouvertes', 'Venez nous rencontrer.', 'Détails de la journée.', $this->req);
        $draftSlug = (string) $this->db->value('SELECT slug FROM site_content WHERE uuid = ?', [$n]);
        $this->enable([$this->a['uuid']]);
        $body = $this->client()->get('/site')->body;
        $this->assertStringNotContainsString('<script>alert', $body);
        $this->assertStringContainsString('&lt;script&gt;', $body);
        // Photos de l'accueil : fichiers statiques présents, texte alternatif renseigné, aucun style en ligne (CSP).
        preg_match_all('#<img[^>]+src="(/assets/img/site/[a-z-]+\.jpg)"[^>]*>#', $body, $imgs);
        $this->assertCount(1, $imgs[1], 'façade (la galerie « Vie du centre » est remplacée par les couvertures d\'actualités)');
        $this->assertStringContainsString('class="hero-photo" role="img" aria-label=', $body, 'photo d\'en-tête : fond CSS décrit pour les lecteurs d\'écran');
        $this->assertStringContainsString('/assets/img/site/accompagnement-individuel.jpg', (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css'));
        $this->assertFileExists(dirname(__DIR__, 2) . '/public/assets/img/site/accompagnement-individuel.jpg');
        foreach ($imgs[0] as $i => $tag) {
            $this->assertFileExists(dirname(__DIR__, 2) . '/public' . $imgs[1][$i]);
            $this->assertMatchesRegularExpression('/alt="[^"]{5,}"/', $tag);
        }
        $this->assertStringContainsString('data-to-top', $body, 'bouton Retour en haut');
        $this->assertStringNotContainsString(' style=', $body);
        // Photos des cartes de services : fournies par la feuille de style, les fichiers doivent exister.
        preg_match_all('#url\("(/assets/img/site/[a-z-]+\.jpg)"\)#', (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/app.css'), $bg);
        $this->assertCount(10, $bg[1], '7 cartes de services + photo du bandeau d\'accueil + photo verticale mobile et tablette');
        foreach ($bg[1] as $f) {
            $this->assertFileExists(dirname(__DIR__, 2) . '/public' . $f);
        }
        $this->assertSame(404, $this->client()->get('/site/actualites/' . $draftSlug)->status, 'brouillon invisible');
        $this->site->publish($this->actor($this->dg), $n, $this->req);
        $this->assertSame(200, $this->client()->get('/site/actualites/' . $draftSlug)->status);
        $this->assertStringContainsString('Journée portes ouvertes', $this->client()->get('/site/actualites')->body);
        $this->assertSame(404, $this->client()->get('/site/pages/presentation')->status, 'page sans version publiée');
        $this->assertSame(404, $this->client()->get('/site/pages/accueil')->status);
        $this->assertSame(404, $this->client()->get('/site/pages/inconnue')->status);
        $this->assertSame(404, $this->client()->get('/site/formulaires/inconnu')->status);
        $an = $this->client()->get('/site/antennes')->body;
        $this->assertStringContainsString($this->a['name'], $an);
        $this->assertStringNotContainsString($this->b['name'], $an, 'antenne non affichée');
        $this->assertSame(200, $this->client()->get('/site/formulaires/contact')->status);
    }

    public function testRequestsAreStoredEncryptedAndModerated(): void
    {
        $this->publishPage();
        $this->enable([$this->a['uuid']]);
        $this->assertSame('ACCEPTE', $this->reqs->submit('CONTACT', $this->form(['antenne' => $this->a['uuid']]), $this->req));
        $row = $this->db->one('SELECT * FROM public_requests');
        $this->assertNotNull($row);
        $this->assertStringNotContainsString('Fictive', (string) $row['payload_enc'], 'chiffré');
        $this->assertSame(64, strlen((string) $row['ip_hash']));
        $this->assertStringNotContainsString($this->req->ip(), (string) $row['ip_hash']);
        $this->assertSame(0, (int) $this->db->value('SELECT COUNT(*) FROM children'), 'aucun dossier enfant créé');
        $a = $this->actor($this->dirA);
        $this->assertCount(1, $this->reqs->requests($a));
        $this->assertCount(0, $this->reqs->requests($this->actor($this->dirB)), 'autre antenne');
        $this->assertCount(1, $this->reqs->requests($this->actor($this->dg)));
        $this->fails(fn () => $this->reqs->requests($this->actor($this->teacher)), HttpException::class);
        $this->fails(fn () => $this->reqs->request($this->actor($this->dirB), $row['uuid'], $this->req), HttpException::class);
        $this->fails(fn () => $this->reqs->handle($this->actor($this->dirB), $row['uuid'], 'TRAITEE', $this->req), HttpException::class);
        $this->assertSame('Mme Fictive', $this->reqs->request($a, $row['uuid'], $this->req)['data']['name']);
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM audit_logs WHERE action = 'site.request_viewed'"));
        $this->assertGreaterThanOrEqual(1, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->dirA['id']]));
        $this->assertSame(0, (int) $this->db->value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND channel = 'PORTAL'", [$this->dirB['id']]));
        $this->fails(fn () => $this->reqs->handle($a, $row['uuid'], 'NOUVELLE', $this->req));
        $this->reqs->handle($a, $row['uuid'], 'EN_COURS', $this->req);
        $this->reqs->handle($a, $row['uuid'], 'TRAITEE', $this->req);
        $this->fails(fn () => $this->reqs->handle($a, $row['uuid'], 'REJETEE', $this->req)); // statut final
        $this->assertSame('TRAITEE', $this->db->value('SELECT status FROM public_requests WHERE uuid = ?', [$row['uuid']]));
        $this->expectException(\PDOException::class); // CHECK : traitée sans responsable impossible
        $this->db->execute("UPDATE public_requests SET status = 'NOUVELLE', handled_by = 1 WHERE uuid = ?", [$row['uuid']]);
    }

    public function testAntispam(): void
    {
        $this->publishPage();
        $this->enable([$this->a['uuid']]);
        // champ piège rempli : réponse identique, rien de stocké
        $this->assertSame('IGNORE', $this->reqs->submit('CONTACT', $this->form(['website' => 'http://spam.test']), $this->req));
        // formulaire rempli trop vite, ou jeton falsifié
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form([], 'CONTACT', 0), $this->req)); // trop vite : message d'attente, pas de perte silencieuse
        $this->assertSame('IGNORE', $this->reqs->submit('CONTACT', $this->form(['_t' => '123.abc']), $this->req));
        $this->assertSame('IGNORE', $this->reqs->submit('CONTACT', $this->form(['_t' => '']), $this->req));
        $this->assertSame(0, $this->n());
        $this->assertSame(4, $this->n("SELECT COUNT(*) FROM site_form_attempts WHERE outcome = 'BOT'"), 'les robots comptent dans la limite');
        // jeton expiré : message, rien de stocké
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form([], 'CONTACT', 8000), $this->req));
        $this->assertSame(0, $this->n());
        $this->assertSame('ok', $this->reqs->checkToken($this->reqs->formToken(time() - 10)));
        $this->assertSame('forged', $this->reqs->checkToken(time() - 10 . '.' . str_repeat('a', 64)));
        $this->req = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.5.5.5']); // nouvelle adresse pour la suite
        // doublon exact : ignoré
        $this->assertSame('ACCEPTE', $this->reqs->submit('CONTACT', $this->form(), $this->req));
        $this->assertSame('IGNORE', $this->reqs->submit('CONTACT', $this->form(), $this->req));
        $this->assertSame(1, $this->n());
        // limite par adresse
        for ($i = 0; $i < PublicRequestService::MAX_PER_HOUR; $i++) {
            try {
                $this->reqs->submit('CONTACT', $this->form(['message' => "Message numéro $i, assez long."]), $this->req);
            } catch (ValidationException) {
            }
        }
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['message' => 'Un autre message valide.']), $this->req));
        $other = new Request('POST', '/', server: ['REMOTE_ADDR' => '10.9.9.9']);
        $this->assertSame('ACCEPTE', $this->reqs->submit('CONTACT', $this->form(['message' => 'Autre adresse, autre message.']), $other));
    }

    public function testValidationOfEachKind(): void
    {
        $this->publishPage();
        $this->enable([$this->a['uuid']]);
        $ip = fn (): Request => new Request('POST', '/', server: ['REMOTE_ADDR' => '10.7.7.' . random_int(2, 250)]);
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['consent' => '']), $ip())); // accord requis
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['phone' => '', 'email' => '']), $ip())); // aucun moyen de contact
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['email' => 'pas-un-email']), $ip()));
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['phone' => 'abc']), $ip()));
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['message' => 'court']), $ip()));
        $this->fails(fn () => $this->reqs->submit('CONTACT', $this->form(['name' => 'A']), $ip()));
        $this->fails(fn () => $this->reqs->submit('INCONNU', $this->form(), $ip()), HttpException::class);
        $pre = fn (array $o = []) => $this->form($o + ['antenne' => $this->a['uuid']], 'PREINSCRIPTION');
        $this->fails(fn () => $this->reqs->submit('PREINSCRIPTION', $pre(['child_birth_year' => '1900']), $ip()));
        $this->fails(fn () => $this->reqs->submit('PREINSCRIPTION', $pre(['need' => 'XXX']), $ip()));
        $this->fails(fn () => $this->reqs->submit('PREINSCRIPTION', $pre(['child_first_name' => '']), $ip()));
        $this->fails(fn () => $this->reqs->submit('PREINSCRIPTION', $pre(['antenne' => $this->b['uuid']]), $ip())); // antenne non affichée
        $this->assertSame('ACCEPTE', $this->reqs->submit('PREINSCRIPTION', $pre(['message' => '']), $ip()));
        $rdv = fn (array $o = []) => $this->form($o + ['antenne' => $this->a['uuid']], 'RDV');
        $this->fails(fn () => $this->reqs->submit('RDV', $rdv(['purpose' => 'XXX']), $ip()));
        $this->fails(fn () => $this->reqs->submit('RDV', $rdv(['period' => 'NUIT']), $ip()));
        $this->fails(fn () => $this->reqs->submit('RDV', $rdv(['wished_date' => gmdate('Y-m-d', strtotime('-1 day'))]), $ip()));
        $this->fails(fn () => $this->reqs->submit('RDV', $rdv(['wished_date' => gmdate('Y-m-d', strtotime('+200 days'))]), $ip()));
        $this->assertSame('ACCEPTE', $this->reqs->submit('RDV', $rdv(['wished_date' => gmdate('Y-m-d', strtotime('+10 days'))]), $ip()));
        $this->assertSame(2, $this->n());
    }

    public function testHttpFormFlowAndNoLeak(): void
    {
        $this->publishPage();
        $this->enable([$this->a['uuid']]);
        $c = $this->client();
        $page = $c->get('/site/formulaires/preinscription');
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('name="website"', $page->body);
        $this->assertStringContainsString('name="_t"', $page->body);
        $this->assertStringContainsString('aucune information de santé', $page->body);
        // envoi immédiat : rien n'est stocké et la personne est invitée à patienter (pas de perte silencieuse)
        $res = $c->post('/site/formulaires/contact', $this->form([], 'CONTACT', 0), true, '10.2.0.1');
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('patienter quelques secondes', $res->body);
        $this->assertSame(0, $this->n());
        $ok = $this->client();
        $ok->get('/site/formulaires/contact');
        $res = $ok->post('/site/formulaires/contact', $this->form(['message' => 'Un vrai message de test.']), true, '10.2.0.2');
        $this->assertContains($res->status, [302, 303]);
        $this->assertSame(1, $this->n());
        $this->assertSame(200, $ok->get('/site/merci')->status);
        // erreur de saisie : 422, valeurs conservées, aucune donnée sensible renvoyée dans les en-têtes
        $bad = $this->client();
        $bad->get('/site/formulaires/contact');
        $res = $bad->post('/site/formulaires/contact', $this->form(['consent' => '', 'name' => 'Nom conservé']), true, '10.2.0.3');
        $this->assertSame(422, $res->status);
        $this->assertStringContainsString('Nom conservé', $res->body);
        // sans jeton CSRF : refusé
        $this->assertSame(419, $this->client()->post('/site/formulaires/contact', $this->form(), false)->status);
    }

    public function testAdminAccessAndSettings(): void
    {
        $this->assertSame(200, $this->client()->loginAs($this->assist)->get('/site-admin')->status);
        $this->assertSame(403, $this->client()->loginAs($this->assist)->get('/site-admin/settings')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get('/site-admin')->status);
        $this->assertSame(403, $this->client()->loginAs($this->teacher)->get('/site-admin/requests')->status);
        $this->assertSame(200, $this->client()->loginAs($this->dg)->get('/site-admin/settings')->status);
        $this->fails(fn () => $this->site->saveSettings($this->actor($this->dg), false, 0, [], $this->req)); // durée invalide
        $this->site->saveSettings($this->actor($this->dg), false, 6, [$this->a['uuid']], $this->req);
        $this->assertSame(1, (int) $this->db->value('SELECT public_listed FROM antennes WHERE id = ?', [$this->a['id']]));
        $this->assertSame(0, (int) $this->db->value('SELECT public_listed FROM antennes WHERE id = ?', [$this->b['id']]));
        $this->assertSame('6', $this->site->setting('site.request_retention_months', '12'));
    }

    public function testModerationShowsFrenchDates(): void
    {
        $this->publishPage();
        $this->enable([$this->a['uuid']]);
        $wish = gmdate('Y-m-d', strtotime('+20 days'));
        $this->assertSame('ACCEPTE', $this->reqs->submit('RDV', $this->form(['purpose' => 'VISITE', 'period' => 'MATIN', 'wished_date' => $wish, 'antenne' => $this->a['uuid']], 'RDV'), $this->req));
        $uuid = (string) $this->db->value('SELECT uuid FROM public_requests ORDER BY id DESC LIMIT 1');
        $this->db->execute("UPDATE public_requests SET created_at = '2026-12-21 07:13:08', consent_at = '2026-12-21 07:13:08' WHERE uuid = ?", [$uuid]);
        $c = $this->client()->loginAs($this->dg);
        $list = $c->get('/site-admin/requests')->body;
        $this->assertStringContainsString('21 déc. 2026 à 07:13', $list);
        $this->assertStringNotContainsString('2026-12-21', $list);
        $detail = $c->get('/site-admin/requests/' . $uuid)->body;
        $this->assertStringContainsString('21 déc. 2026 à 07:13', $detail);
        $this->assertStringContainsString(fr_date($wish), $detail);
        $this->assertStringNotContainsString('2026-12-21', $detail);
    }

    public function testFrenchDateHelpers(): void
    {
        $this->assertSame('21 déc. 2026', fr_day('2026-12-21'));
        $this->assertSame('1 mars 2030', fr_day('2030-03-01 00:00:00'));
        $this->assertSame('', fr_day(null));
        $this->assertSame('pas une date', fr_day('pas une date'));
        $this->assertSame('21 déc. 2026 à 07:13', fr_dt('2026-12-21 07:13:08'));
        $this->assertSame('—', fr_dt(null));
        $this->assertSame('07:13', fr_hm('2026-12-21 07:13:08'));
        $this->assertSame('—', fr_hm(''));
    }

    public function testPurgeRemovesOldRequestsOnly(): void
    {
        $this->publishPage();
        $this->enable([$this->a['uuid']]);
        $this->reqs->submit('CONTACT', $this->form(['antenne' => $this->a['uuid']]), $this->req);
        $this->reqs->submit('CONTACT', $this->form(['antenne' => $this->a['uuid'], 'message' => 'Une autre demande ancienne.']), $this->req);
        $this->db->execute('UPDATE public_requests SET created_at = ? ORDER BY id LIMIT 1', [gmdate('Y-m-d H:i:s', strtotime('-13 months'))]);
        $this->assertSame(1, $this->reqs->purge(12));
        $this->assertSame(1, $this->n());
        $this->assertSame(1, $this->n("SELECT COUNT(*) FROM audit_logs WHERE action = 'site.requests_purged'"));
    }

    public function testNewsListIsPaginatedSoOlderArticlesStayReachable(): void
    {
        $this->publishPage();
        $this->enable();
        $by = (int) $this->dg['id'];
        for ($i = 1; $i <= 20; $i++) {
            $this->db->execute("INSERT INTO site_content (uuid, kind, slug, title, summary, body, status, live_key, created_by, published_by, published_at, self_published, created_at, updated_at)
                VALUES (UUID(), 'NEWS', ?, ?, 'Résumé fictif', 'Texte fictif', 'PUBLIE', ?, ?, ?, DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY), 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                ["pagin-$i", "Article fictif numéro $i", "pagin-$i", $by, $by, $i]);
        }
        $p1 = $this->client()->get('/site/actualites');
        $this->assertSame(9, substr_count($p1->body, 'class="news-card'));
        $this->assertStringContainsString('Article fictif numéro 1<', $p1->body);
        $this->assertStringNotContainsString('Article fictif numéro 10<', $p1->body);
        $this->assertStringContainsString('page=2', $p1->body);
        $p3 = $this->client()->get('/site/actualites', ['page' => '3']);
        $this->assertSame(2, substr_count($p3->body, 'class="news-card'));
        $this->assertStringContainsString('Article fictif numéro 20<', $p3->body);
        $this->assertSame(2, substr_count($this->client()->get('/site/actualites', ['page' => '99'])->body, 'class="news-card'), 'page hors limites ramenée à la dernière');
        $this->assertSame(200, $this->client()->get('/site/actualites', ['page' => 'abc'])->status);
    }
}
