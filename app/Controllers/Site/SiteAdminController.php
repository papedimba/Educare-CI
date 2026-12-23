<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Site\PublicRequestService;
use App\Services\Site\SiteCmsService;
use App\Services\Site\SiteStarterService;
use App\Services\Site\SiteMediaService;
use App\Exceptions\HttpException;
use App\Services\Site\SiteService;

/** Gestion du site public par le personnel : contenus, demandes reçues, réglages. */
final class SiteAdminController extends BaseController
{
    private function s(): SiteService
    {
        return $this->c->get(SiteService::class);
    }

    private function cms(): SiteCmsService
    {
        return $this->c->get(SiteCmsService::class);
    }

    private function media(): SiteMediaService
    {
        return $this->c->get(SiteMediaService::class);
    }

    private function q(): PublicRequestService
    {
        return $this->c->get(PublicRequestService::class);
    }

    /** Image choisie : un fichier envoyé depuis l'ordinateur l'emporte sur la vignette cochée. */
    private function picked(Request $r, string $prefix, string $current): string
    {
        $file = $r->files[$prefix . '_file'] ?? null;
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $current;
        }
        $alt = $r->str($prefix . '_alt');
        return 'media:' . $this->media()->upload($this->actor($r), $file, mb_substr($alt, 0, 120), $alt, $r->str($prefix . '_rights') === '1', $r);
    }

    /** Photo du bandeau choisie depuis le formulaire d'un contenu de page (rien à faire si elle ne change pas). */
    private function setBanner(Request $r, string $slug, string $photo): void
    {
        $p = $this->cms()->pageInfo($slug);
        if ($p !== null && (string) $p['banner_photo'] !== $photo) {
            $this->cms()->updatePage($this->actor($r), (string) $p['uuid'], (string) $p['label'], $photo, (string) $p['banner_intro'], $r);
        }
    }

    private function go(callable $fn, string $ok, string $to): Response
    {
        try {
            $fn();
            $this->flash('success', $ok);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    public function index(Request $r): Response
    {
        $a = $this->actor($r);
        $history = $r->input('historique') === '1';
        return $this->view('site_admin/index', ['title' => 'Site public', 'history' => $history, 'items' => $this->s()->contents($a, $history), 'pages' => $this->cms()->labels(), 'photos' => SiteCmsService::PHOTOS, 'media' => $this->cms()->mediaChoices(), 'enabled' => $this->s()->enabled(), 'canEdit' => $a->can('site.edit')]);
    }

    public function createContent(Request $r): Response
    {
        $publish = $r->str('action') === 'publish';
        try {
            [$kind, $slug] = array_pad(explode(':', $r->str('kind'), 2), 2, '');
            $image = $this->picked($r, 'cover', $r->str('cover'));
            $uuid = $this->s()->createAndMaybePublish($this->actor($r), $kind, $slug, $r->str('title'), $r->str('summary'), $r->str('body'), $r, $image, $publish);
            if ($kind === 'PAGE' && $image !== '') {
                $this->setBanner($r, $slug, $image);
            }
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/site-admin');
        }
        $this->flash('success', $publish ? 'Contenu publié.' : 'Brouillon enregistré.');
        return $this->redirect("/site-admin/contents/$uuid");
    }

    public function showContent(Request $r): Response
    {
        $a = $this->actor($r);
        $c = $this->s()->content($a, $r->params['uuid']);
        return $this->view('site_admin/content', [
            // la page d'accueil n'a pas de bandeau : ses photos se changent dans « Images »
            'pageInfo' => $c['kind'] === 'PAGE' && $c['slug'] !== 'accueil' ? $this->cms()->pageInfo((string) $c['slug']) : null,
            'title' => 'Contenu — ' . $c['title'], 'c' => $c, 'pages' => $this->cms()->labels(), 'photos' => SiteCmsService::PHOTOS, 'media' => $this->cms()->mediaChoices(),
            'canEdit' => $a->can('site.edit') && $c['status'] !== 'ARCHIVE',
            'canPublish' => $a->can('site.publish'),
            'canArchive' => $a->can('site.publish') && $c['status'] === 'PUBLIE', 'canVersion' => $a->can('site.edit') && $c['status'] === 'ARCHIVE',
        ]);
    }

    public function updateContent(Request $r): Response
    {
        $publish = $r->str('action') === 'publish';
        $to = '/site-admin/contents/' . $r->params['uuid'];
        try {
            $c = $this->s()->content($this->actor($r), $r->params['uuid']);
            $image = $this->picked($r, 'cover', $r->str('cover'));
            $to = '/site-admin/contents/' . $this->s()->save($this->actor($r), $r->params['uuid'], $r->str('title'), $r->str('summary'), $r->str('body'), $r, $image, $publish);
            if ($c['kind'] === 'PAGE' && isset($r->post['cover'])) {
                $this->setBanner($r, (string) $c['slug'], $image);
            }
            $this->flash('success', $publish ? 'Contenu publié.' : 'Brouillon enregistré.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    public function newVersion(Request $r): Response
    {
        $to = '/site-admin/contents/' . $r->params['uuid'];
        try {
            $to = '/site-admin/contents/' . $this->s()->newVersion($this->actor($r), $r->params['uuid'], $r);
            $this->flash('success', 'Nouvelle version en brouillon.');
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect($to);
    }

    public function publish(Request $r): Response
    {
        return $this->go(fn () => $this->s()->publish($this->actor($r), $r->params['uuid'], $r), 'Contenu publié.', '/site-admin/contents/' . $r->params['uuid']);
    }

    public function archive(Request $r): Response
    {
        return $this->go(fn () => $this->s()->archive($this->actor($r), $r->params['uuid'], $r), 'Contenu archivé (retiré du site).', '/site-admin/contents/' . $r->params['uuid']);
    }

    // ---------- CMS : pages libres et menu ----------

    public function pages(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('site_admin/pages', ['title' => 'Pages du site', 'rows' => $this->cms()->pages($a), 'photos' => SiteCmsService::PHOTOS, 'media' => $this->cms()->mediaChoices(), 'canEdit' => $a->can('site.edit'), 'canManage' => $a->can('site.manage')]);
    }

    public function createPage(Request $r): Response
    {
        try {
            $uuid = $this->cms()->createPage($this->actor($r), $r->str('label'), $r->str('slug'), $this->picked($r, 'photo', $r->str('photo')), $r->str('intro'), $r->str('menu') === '1', $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/site-admin/pages');
        }
        $slug = (string) $this->cms()->page($this->actor($r), $uuid)['slug'];
        $body = $r->str('body');
        if (trim($body) === '') {
            $this->flash('success', 'Page créée. Ajoutez son texte depuis « Contenus » pour la mettre en ligne.');
            return $this->redirect("/site-admin/pages/$uuid");
        }
        try {
            $publish = $r->str('action') === 'publish';
            $this->s()->createAndMaybePublish($this->actor($r), 'PAGE', $slug, $r->str('label'), '', $body, $r, '', $publish);
            $this->flash('success', $publish ? 'Page créée et publiée.' : 'Page créée, texte enregistré en brouillon.');
        } catch (ValidationException $e) {
            $this->flash('danger', 'Page créée, mais le texte n\'a pas été enregistré : ' . implode(' ', array_values($e->errors)));
        }
        return $this->redirect("/site-admin/pages/$uuid");
    }

    public function installStarter(Request $r): Response
    {
        try {
            $d = $this->c->get(SiteStarterService::class)->install($this->actor($r), $r->str('replace_menu') === '1', $r);
            $this->flash('success', sprintf('Pages types installées et publiées : %d page(s), %d actualité, %d entrée(s) de menu ; %d page(s) déjà rédigée(s) conservée(s).', $d['pages'], $d['news'], $d['menu'], $d['kept']));
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
        }
        return $this->redirect('/site-admin/pages');
    }

    public function showPage(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('site_admin/page', ['title' => 'Page du site', 'p' => $this->cms()->page($a, $r->params['uuid']), 'photos' => SiteCmsService::PHOTOS, 'media' => $this->cms()->mediaChoices(), 'canEdit' => $a->can('site.edit'), 'canManage' => $a->can('site.manage')]);
    }

    public function updatePage(Request $r): Response
    {
        $to = '/site-admin/pages/' . $r->params['uuid'];
        return $this->go(fn () => $this->cms()->updatePage($this->actor($r), $r->params['uuid'], $r->str('label'), $this->picked($r, 'photo', $r->str('photo')), $r->str('intro'), $r), 'Page enregistrée.', $to);
    }

    public function retirePage(Request $r): Response
    {
        try {
            $this->cms()->retirePage($this->actor($r), $r->params['uuid'], $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/site-admin/pages/' . $r->params['uuid']);
        }
        $this->flash('success', 'Page retirée du site et du menu.');
        return $this->redirect('/site-admin/pages');
    }

    public function menu(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('site_admin/menu', ['title' => 'Menu du site', 'tree' => $this->cms()->menuTree($a), 'groups' => $this->cms()->groups($a), 'pages' => $this->cms()->labels(), 'system' => SiteCmsService::SYSTEM_ITEMS]);
    }

    public function addMenuItem(Request $r): Response
    {
        $kind = $r->str('kind');
        $target = $kind === 'PAGE' ? $r->str('page') : ($kind === 'SYSTEM' ? $r->str('system') : '');
        return $this->go(fn () => $this->cms()->addItem($this->actor($r), $kind, $target, $r->str('label'), $r->str('parent'), $r), 'Entrée ajoutée au menu.', '/site-admin/menu');
    }

    public function updateMenuItem(Request $r): Response
    {
        return $this->go(fn () => $this->cms()->updateItem($this->actor($r), $r->params['uuid'], $r->str('label'), $r->str('visible') === '1', $r->str('parent'), $r), 'Entrée enregistrée.', '/site-admin/menu');
    }

    public function moveMenuItem(Request $r): Response
    {
        return $this->go(fn () => $this->cms()->moveItem($this->actor($r), $r->params['uuid'], $r->str('direction'), $r), 'Ordre modifié.', '/site-admin/menu');
    }

    public function deleteMenuItem(Request $r): Response
    {
        return $this->go(fn () => $this->cms()->deleteItem($this->actor($r), $r->params['uuid'], $r), 'Entrée supprimée du menu.', '/site-admin/menu');
    }

    public function requests(Request $r): Response
    {
        $st = $r->str('status');
        return $this->view('site_admin/requests', ['title' => 'Demandes du site public', 'rows' => $this->q()->requests($this->actor($r), $st), 'status' => $st, 'statuses' => PublicRequestService::STATUSES, 'kinds' => PublicRequestService::KINDS]);
    }

    public function showRequest(Request $r): Response
    {
        $x = $this->q()->request($this->actor($r), $r->params['uuid'], $r);
        return $this->view('site_admin/request', ['title' => 'Demande du site public', 'x' => $x, 'kinds' => PublicRequestService::KINDS, 'statuses' => PublicRequestService::STATUSES, 'needs' => PublicRequestService::NEEDS, 'purposes' => PublicRequestService::PURPOSES, 'periods' => PublicRequestService::PERIODS]);
    }

    public function handleRequest(Request $r): Response
    {
        return $this->go(fn () => $this->q()->handle($this->actor($r), $r->params['uuid'], $r->str('status'), $r), 'Statut mis à jour.', '/site-admin/requests/' . $r->params['uuid']);
    }

    public function settings(Request $r): Response
    {
        return $this->view('site_admin/settings', ['title' => 'Réglages du site public'] + $this->s()->settings($this->actor($r)));
    }

    public function saveSettings(Request $r): Response
    {
        $listed = array_values(array_filter((array) ($r->post['antennes'] ?? []), 'is_string'));
        return $this->go(function () use ($r, $listed): void {
            $identity = (array) ($r->post['identity'] ?? []);
            if (is_array($identity['hero'] ?? null)) {
                $photo = $identity['hero']['photo'] ?? '';
                $identity['hero']['photo'] = $this->picked($r, 'hero', is_string($photo) ? $photo : '');
            }
            if (is_array($identity['about'] ?? null)) {
                $photo = $identity['about']['photo'] ?? '';
                $identity['about']['photo'] = $this->picked($r, 'about', is_string($photo) ? $photo : '');
            }
            $this->s()->saveSettings($this->actor($r), $r->str('enabled') === '1', (int) $r->str('retention'), $listed, $r, null, array_map(static fn ($u) => is_string($u) ? $u : '', (array) ($r->post['social'] ?? [])), $identity, array_map(static fn ($u) => is_string($u) ? $u : '', (array) ($r->post['carousel'] ?? [])));
        }, 'Réglages enregistrés.', '/site-admin/settings');
    }

    public function mediaIndex(Request $r): Response
    {
        $a = $this->actor($r);
        return $this->view('site_admin/media', ['title' => 'Images du site', 'rows' => $this->media()->list($a), 'canEdit' => $a->can('site.edit'), 'canManage' => $a->can('site.manage'), 'canPublish' => $a->can('site.publish'), 'slots' => \App\Services\Site\SiteMediaService::slots(), 'replaced' => $this->media()->replacements()]);
    }

    public function mediaUpload(Request $r): Response
    {
        if (str_contains((string) $r->header('Accept'), 'application/json')) { // envoi depuis l'éditeur de texte
            try {
                return Response::json(['uuid' => $this->media()->upload($this->actor($r), $r->files['file'] ?? null, $r->str('title'), $r->str('alt'), $r->str('rights') === '1', $r)]);
            } catch (ValidationException $e) {
                return Response::json(['error' => implode(' ', array_values($e->errors))], 422);
            }
        }
        return $this->go(fn () => $this->media()->upload($this->actor($r), $r->files['file'] ?? null, $r->str('title'), $r->str('alt'), $r->str('rights') === '1', $r), 'Image ajoutée.', '/site-admin/media');
    }

    public function mediaFile(Request $r): Response
    {
        $a = $this->actor($r);
        $bytes = ($a->can('site.edit') || $a->can('site.publish') || $a->can('site.manage')) ? $this->media()->bytes($r->params['uuid']) : null;
        if ($bytes === null) {
            throw HttpException::notFound();
        }
        return new Response(200, $bytes, ['Content-Type' => 'image/jpeg', 'Content-Length' => (string) strlen($bytes), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-cache']);
    }

    public function mediaUpdate(Request $r): Response
    {
        return $this->go(fn () => $this->media()->update($this->actor($r), $r->params['uuid'], $r->str('title'), $r->str('alt'), $r->files['file'] ?? null, $r->str('rights') === '1', $r), 'Image modifiée.', '/site-admin/media');
    }

    public function photoFile(Request $r): Response
    {
        $a = $this->actor($r);
        $bytes = ($a->can('site.edit') || $a->can('site.publish') || $a->can('site.manage')) ? $this->media()->slotBytes($r->params['item']) : null;
        if ($bytes === null) {
            throw HttpException::notFound();
        }
        return new Response(200, $bytes, ['Content-Type' => 'image/jpeg', 'Content-Length' => (string) strlen($bytes), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-cache']);
    }

    public function photoReplace(Request $r): Response
    {
        return $this->go(fn () => $this->media()->replaceSlot($this->actor($r), $r->params['item'], $r->files['file'] ?? null, $r->str('alt'), $r->str('rights') === '1', $r), 'Photo remplacée.', '/site-admin/media');
    }

    public function photoRestore(Request $r): Response
    {
        return $this->go(fn () => $this->media()->restoreSlot($this->actor($r), $r->params['item'], $r), 'Photo d\'origine rétablie.', '/site-admin/media');
    }

    public function mediaRetire(Request $r): Response
    {
        return $this->go(fn () => $this->media()->retire($this->actor($r), $r->params['uuid'], $r), 'Image retirée.', '/site-admin/media');
    }
}
