<?php
declare(strict_types=1);

namespace App\Controllers\Site;

use App\Controllers\BaseController;
use App\Core\Request;
use App\Core\Response;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Site\PublicRequestService;
use App\Services\Site\SiteCmsService;
use App\Services\Site\SiteMediaService;
use App\Services\Site\SiteService;

/** Site public (anonyme). Lecture seule hormis les formulaires ; désactivé tant que `site.enabled` ≠ 1 (404). */
final class PublicSiteController extends BaseController
{
    private function site(): SiteService
    {
        $s = $this->c->get(SiteService::class);
        if (!$s->enabled()) {
            throw HttpException::notFound();
        }
        return $s;
    }

    /** Image téléversée (diffusée par l'application ; 404 tant que le site est désactivé ou si l'image est retirée). */
    public function media(Request $r): Response
    {
        $this->site();
        $bytes = $this->c->get(SiteMediaService::class)->bytes($r->params['item'] ?? '');
        if ($bytes === null) {
            throw HttpException::notFound();
        }
        return new Response(200, $bytes, ['Content-Type' => 'image/jpeg', 'Content-Length' => (string) strlen($bytes), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=300']);
    }

    public function photo(Request $r): Response
    {
        $this->site();
        $bytes = $this->c->get(SiteMediaService::class)->slotBytes($r->params['item'] ?? '');
        if ($bytes === null) {
            throw HttpException::notFound();
        }
        return new Response(200, $bytes, ['Content-Type' => 'image/jpeg', 'Content-Length' => (string) strlen($bytes), 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'public, max-age=300']);
    }

    private function page(string $template, string $title, array $data = [], int $status = 200): Response
    {
        $s = $this->site();
        $antennes = $s->publicAntennes();
        $menu = $this->c->get(SiteCmsService::class)->publicMenu($s->liveSlugs(), $antennes !== []);
        $live = $s->liveSlugs();
        $legal = [];
        foreach (['mentions-legales' => 'Mentions légales', 'politique-de-confidentialite' => 'Politique de confidentialité', 'confidentialite' => 'Politique de confidentialité'] as $slug => $label) {
            if (in_array($slug, $live, true) && !in_array($label, $legal, true)) {
                $legal['/site/pages/' . $slug] = $label;
            }
        }
        return $this->view($template, $data + ['title' => $title, 'menu' => $menu, 'antennes' => $antennes, 'social' => $s->socialLinks(), 'identity' => $s->identity(), 'legal' => $legal, 'photoAlt' => array_map(static fn (array $x): string => $x['alt'], $this->c->get(SiteMediaService::class)->replacements())], $status, 'layout_public');
    }

    public function home(Request $r): Response
    {
        $s = $this->site();
        $cs = $s->carousel();
        $latest = $s->liveNews(max(3, $cs['news']));
        return $this->page('site/home', 'Accueil', ['doc' => $s->livePage('accueil'), 'live' => $s->liveSlugs(), 'carousel' => $cs, 'news' => array_slice($latest, 0, $cs['news']), 'latest' => array_slice($latest, 0, 3)]);
    }

    public function show(Request $r): Response
    {
        $slug = $r->params['item'];
        $info = $this->c->get(SiteCmsService::class)->pageInfo($slug);
        if ($info === null || $slug === 'accueil') {
            throw HttpException::notFound();
        }
        $c = $this->site()->livePage($slug);
        if ($c === null) {
            throw HttpException::notFound();
        }
        return $this->page('site/page', (string) $c['title'], ['doc' => $c, 'pageInfo' => $info]);
    }

    public function news(Request $r): Response
    {
        return $this->page('site/news', 'Actualités', ['list' => $this->site()->liveNewsPage((int) ($r->query['page'] ?? 1))]);
    }

    public function newsItem(Request $r): Response
    {
        $n = $this->site()->liveNewsItem($r->params['item']);
        if ($n === null) {
            throw HttpException::notFound();
        }
        return $this->page('site/news_item', (string) $n['title'], ['item' => $n]);
    }

    public function antennes(Request $r): Response
    {
        return $this->page('site/antennes', 'Nos antennes');
    }

    private function form(string $kind, Request $r, array $errors = [], array $old = [], int $status = 200): Response
    {
        $titles = ['CONTACT' => 'Nous contacter', 'PREINSCRIPTION' => 'Demande de préinscription', 'RDV' => 'Demander un rendez-vous'];
        return $this->page('site/form', $titles[$kind], ['kind' => $kind, 'errors' => $errors, 'old' => $old, 'token' => $this->c->get(PublicRequestService::class)->formToken(), 'needs' => PublicRequestService::NEEDS, 'purposes' => PublicRequestService::PURPOSES, 'periods' => PublicRequestService::PERIODS], $status);
    }

    private function kindOf(Request $r): string
    {
        return ['contact' => 'CONTACT', 'preinscription' => 'PREINSCRIPTION', 'rendez-vous' => 'RDV'][$r->params['form'] ?? ''] ?? throw HttpException::notFound();
    }

    public function showForm(Request $r): Response
    {
        $this->site();
        return $this->form($this->kindOf($r), $r);
    }

    public function submit(Request $r): Response
    {
        $this->site();
        $kind = $this->kindOf($r);
        try {
            $this->c->get(PublicRequestService::class)->submit($kind, $r->post, $r);
        } catch (ValidationException $e) {
            $old = $r->post;
            unset($old['_token'], $old['_t'], $old['website']);
            return $this->form($kind, $r, $e->errors, $old, 422);
        }
        $this->session()->flash('success', 'Merci : votre demande a bien été reçue. Nous vous recontacterons.');
        return $this->redirect('/site/merci');
    }

    public function thanks(Request $r): Response
    {
        return $this->page('site/thanks', 'Merci');
    }
}
