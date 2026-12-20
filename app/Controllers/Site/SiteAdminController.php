<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\ValidationException;
use App\Services\Site\PublicRequestService;
use App\Services\Site\SiteService;

/** Gestion du site public par le personnel : contenus, demandes reçues, réglages. */
final class SiteAdminController extends BaseController
{
    private function s(): SiteService
    {
        return $this->c->get(SiteService::class);
    }

    private function q(): PublicRequestService
    {
        return $this->c->get(PublicRequestService::class);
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
        return $this->view('site_admin/index', ['title' => 'Site public', 'items' => $this->s()->contents($a), 'pages' => SiteService::PAGES, 'enabled' => $this->s()->enabled(), 'canEdit' => $a->can('site.edit')]);
    }

    public function createContent(Request $r): Response
    {
        try {
            [$kind, $slug] = array_pad(explode(':', $r->str('kind'), 2), 2, '');
            $uuid = $this->s()->create($this->actor($r), $kind, $slug, $r->str('title'), $r->str('summary'), $r->str('body'), $r);
        } catch (ValidationException $e) {
            $this->flash('danger', implode(' ', array_values($e->errors)));
            return $this->redirect('/site-admin');
        }
        $this->flash('success', 'Brouillon créé.');
        return $this->redirect("/site-admin/contents/$uuid");
    }

    public function showContent(Request $r): Response
    {
        $a = $this->actor($r);
        $c = $this->s()->content($a, $r->params['uuid']);
        return $this->view('site_admin/content', [
            'title' => 'Contenu — ' . $c['title'], 'c' => $c, 'pages' => SiteService::PAGES,
            'canEdit' => $a->can('site.edit') && $c['status'] === 'BROUILLON' && (int) $c['created_by'] === $a->id,
            'canPublish' => $a->can('site.publish') && $c['status'] === 'BROUILLON' && (int) $c['created_by'] !== $a->id,
            'canArchive' => $a->can('site.publish') && $c['status'] === 'PUBLIE', 'canVersion' => $a->can('site.edit') && $c['status'] !== 'BROUILLON',
        ]);
    }

    public function updateContent(Request $r): Response
    {
        return $this->go(fn () => $this->s()->update($this->actor($r), $r->params['uuid'], $r->str('title'), $r->str('summary'), $r->str('body'), $r), 'Brouillon enregistré.', '/site-admin/contents/' . $r->params['uuid']);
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
        return $this->go(fn () => $this->s()->publish($this->actor($r), $r->params['uuid'], $r->str('confirm') === '1', $r), 'Contenu publié.', '/site-admin/contents/' . $r->params['uuid']);
    }

    public function archive(Request $r): Response
    {
        return $this->go(fn () => $this->s()->archive($this->actor($r), $r->params['uuid'], $r), 'Contenu archivé (retiré du site).', '/site-admin/contents/' . $r->params['uuid']);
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
        return $this->go(fn () => $this->s()->saveSettings($this->actor($r), $r->str('enabled') === '1', (int) $r->str('retention'), $listed, $r), 'Réglages enregistrés.', '/site-admin/settings');
    }
}
