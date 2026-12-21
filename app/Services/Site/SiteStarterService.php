<?php

declare(strict_types=1);

namespace App\Services\Site;

use App\Core\Database;
use App\Core\Request;
use App\Exceptions\HttpException;
use App\Services\Actor;
use App\Services\AuditLogger;

/**
 * Installe en un clic les pages, le menu et la première actualité du cahier des charges, déjà publiés (voir `StarterContent`).
 * Idempotent : une page qui a déjà un texte publié n'est jamais écrasée ; un brouillon existant est conservé.
 */
final class SiteStarterService
{
    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly SiteService $site,
        private readonly SiteCmsService $cms,
    ) {
    }

    /** @return array{pages:int,kept:int,menu:int,news:int} */
    public function install(Actor $actor, bool $replaceMenu, Request $request): array
    {
        foreach (['site.edit', 'site.publish', 'site.manage'] as $p) {
            if (!$actor->can($p)) {
                throw HttpException::forbidden();
            }
        }
        $done = ['pages' => 0, 'kept' => 0, 'menu' => 0, 'news' => 0];
        foreach (StarterContent::pages() as $slug => [$label, $photo, $intro, $title, $text]) {
            if ($this->cms->pageInfo($slug) === null) {
                $this->cms->createPage($actor, $label, $slug, $photo, $intro, false, $request);
            }
            $busy = $this->db->one("SELECT id FROM site_content WHERE kind = 'PAGE' AND slug = ? AND status IN ('PUBLIE','BROUILLON')", [$slug]);
            if ($busy !== null) {
                $done['kept']++;
                continue;
            }
            $this->site->createAndMaybePublish($actor, 'PAGE', $slug, $title, '', $text, $request, '', true);
            $done['pages']++;
        }
        if ((int) $this->db->value("SELECT COUNT(*) FROM site_content WHERE kind = 'NEWS'") === 0) {
            [$title, $summary, $text, $cover] = StarterContent::news();
            $this->site->createAndMaybePublish($actor, 'NEWS', '', $title, $summary, $text, $request, $cover, true);
            $done['news'] = 1;
        }
        if ($replaceMenu) {
            $done['menu'] = $this->cms->replaceMenu($actor, StarterContent::menu(), $request);
        }
        $this->audit->log('site.starter_installed', $actor->id, 'site', 'starter', null, $done + ['menu_replaced' => $replaceMenu], null, $request);
        return $done;
    }
}
