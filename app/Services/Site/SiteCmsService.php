<?php
declare(strict_types=1);

namespace App\Services\Site;

use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Services\Actor;
use App\Services\AuditLogger;

/**
 * CMS du site public : pages libres (adresse, libellé, photo de bandeau) et menu éditable (ordre, rubriques, visibilité).
 * Le texte des pages reste dans `site_content` (brouillon → publication par une autre personne) : ce service ne porte que la structure.
 * La photo d'une page se choisit dans la bibliothèque fournie avec l'application ou parmi les images téléversées (`SiteMediaService`).
 */
final class SiteCmsService
{
    /** Bibliothèque de photos : clé (public/assets/img/site/<clé>.jpg) => [libellé pour la direction, texte alternatif]. */
    public const PHOTOS = [
        'batiment' => ['Façade du centre', 'Façade du centre CESPSY'],
        'accompagnement-individuel' => ['Professionnelle et enfant (briques)', 'Une professionnelle et un enfant construisent ensemble avec des briques de couleur'],
        'accompagnement' => ['Entretien dans un salon calme', 'Une professionnelle écoute un enfant qui dessine, dans un salon calme'],
        'therapie' => ['Séance de puzzle', 'Une professionnelle et un enfant jouent avec un puzzle de lettres et de formes'],
        'scolarisation' => ['Enfant qui écrit à son pupitre', 'Un enfant écrit dans son cahier à son pupitre'],
        'internat' => ['Internat', 'Un éducateur et un enfant discutent dans une chambre'],
        'transport' => ['Transport des enfants', 'Un accompagnateur aide des enfants à monter dans le véhicule du centre'],
        'formation-professionnels' => ['Formation en salle', 'Des professionnels suivent une formation en salle'],
        'formation-aesh' => ['Formation : table de travail', 'Des participants autour d\'une table lors d\'une formation'],
        'loisirs' => ['Loisirs : football', 'Des enfants et des animateurs jouent au football'],
        'sensibilisation' => ['Journée de sensibilisation', 'Enfants et adultes réunis lors d\'une journée de sensibilisation à l\'autisme'],
        'communaute' => ['Enfants, familles et tambour', 'Enfants, familles et professionnels réunis autour d\'une activité musicale et de dessins'],
    ];

    /** Pages et formulaires fixes du site, que le menu peut pointer : clé => [libellé par défaut, adresse]. */
    public const SYSTEM_ITEMS = [
        'home' => ['Accueil', '/site'],
        'news' => ['Actualités', '/site/actualites'],
        'antennes' => ['Antennes', '/site/antennes'],
        'contact' => ['Contact', '/site/formulaires/contact'],
        'preinscription' => ['Demande de préinscription', '/site/formulaires/preinscription'],
        'rendez-vous' => ['Demande de rendez-vous', '/site/formulaires/rendez-vous'],
    ];

    public const MAX_MENU_ITEMS = 60;
    public const MAX_PAGES = 100;

    public function __construct(private readonly Database $db, private readonly AuditLogger $audit)
    {
    }

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    private function needAny(Actor $actor): void
    {
        if (!$actor->can('site.edit') && !$actor->can('site.publish') && !$actor->can('site.manage')) {
            throw HttpException::forbidden();
        }
    }

    private static function clean(string $s): string
    {
        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s));
    }

    private static function slugify(string $text): string
    {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($text)) ?: '';
        $t = trim((string) preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        return substr($t, 0, 60);
    }

    // ---------- pages ----------

    /** @return list<array<string,mixed>> pages non retirées, avec leur état de publication */
    public function pages(Actor $actor): array
    {
        $this->needAny($actor);
        return $this->db->all("SELECT p.uuid, p.slug, p.label, p.banner_photo, p.banner_intro, p.is_system, m.title AS media_title,
                EXISTS (SELECT 1 FROM site_content c WHERE c.kind = 'PAGE' AND c.slug = p.slug AND c.status = 'PUBLIE') AS is_live,
                EXISTS (SELECT 1 FROM site_content c WHERE c.kind = 'PAGE' AND c.slug = p.slug AND c.status = 'BROUILLON') AS has_draft,
                (SELECT COUNT(*) FROM site_menu_items m WHERE m.kind = 'PAGE' AND m.target = p.slug) AS in_menu
            FROM site_pages p LEFT JOIN site_media m ON CONCAT('media:', m.uuid) = p.banner_photo AND m.retired_at IS NULL WHERE p.retired_at IS NULL ORDER BY p.is_system DESC, p.id");
    }

    /** @return array<string,string> slug => libellé des pages non retirées (liste déroulante des contenus) */
    public function labels(): array
    {
        $out = [];
        foreach ($this->db->all('SELECT slug, label FROM site_pages WHERE retired_at IS NULL ORDER BY is_system DESC, id') as $r) {
            $out[(string) $r['slug']] = (string) $r['label'];
        }
        return $out;
    }

    /** @return array<string,mixed>|null page non retirée (lecture publique) */
    public function pageInfo(string $slug): ?array
    {
        return $this->db->one("SELECT p.uuid, p.slug, p.label, p.banner_photo, p.banner_intro, p.is_system, m.alt_text AS media_alt FROM site_pages p LEFT JOIN site_media m ON CONCAT('media:', m.uuid) = p.banner_photo AND m.retired_at IS NULL WHERE p.slug = ? AND p.retired_at IS NULL", [$slug]);
    }

    /** @return list<array<string,mixed>> images téléversées proposées pour les bandeaux */
    public function mediaChoices(): array
    {
        return $this->db->all('SELECT uuid, title FROM site_media WHERE retired_at IS NULL ORDER BY title LIMIT 300');
    }

    /** @return array<string,mixed> */
    public function page(Actor $actor, string $uuid): array
    {
        $this->needAny($actor);
        $p = $this->db->one('SELECT * FROM site_pages WHERE uuid = ? AND retired_at IS NULL', [$uuid]);
        if ($p === null) {
            throw HttpException::notFound();
        }
        return $p;
    }

    /** @return array{0:string,1:string} photo (clé ou ''), phrase d'introduction */
    private function validateBanner(string $photo, string $intro): array
    {
        $photo = trim($photo);
        $intro = self::clean($intro);
        $e = [];
        if (str_starts_with($photo, 'media:')) {
            if ($this->db->one('SELECT id FROM site_media WHERE uuid = ? AND retired_at IS NULL', [substr($photo, 6)]) === null) {
                $e['photo'] = 'Image inconnue ou retirée : choisissez-en une autre.';
            }
        } elseif ($photo !== '' && !isset(self::PHOTOS[$photo])) {
            $e['photo'] = 'Photo inconnue : choisissez-la dans la liste.';
        }
        if (mb_strlen($intro) > 200) {
            $e['intro'] = 'Phrase d\'introduction : 200 caractères maximum.';
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        return [$photo, $intro];
    }

    private function validateLabel(string $label, int $max): string
    {
        $label = self::clean($label);
        if (mb_strlen($label) < 2 || mb_strlen($label) > $max) {
            throw new ValidationException(['label' => "Libellé de 2 à $max caractères."]);
        }
        return $label;
    }

    /** Crée la page (structure seulement) ; son texte se rédige ensuite comme un brouillon. @return string uuid */
    public function createPage(Actor $actor, string $label, string $slug, string $photo, string $intro, bool $addToMenu, Request $request): string
    {
        $this->need($actor, 'site.edit');
        $label = $this->validateLabel($label, 100);
        [$photo, $intro] = $this->validateBanner($photo, $intro);
        $slug = trim($slug) === '' ? self::slugify($label) : trim($slug);
        if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > 60) {
            throw new ValidationException(['slug' => 'Adresse : minuscules, chiffres et tirets seulement (60 caractères au plus), sans accent ni espace.']);
        }
        // l'adresse d'une page retirée reste réservée (éviter qu'un ancien lien affiche un autre contenu)
        if ($this->db->one('SELECT id FROM site_pages WHERE slug = ?', [$slug]) !== null) {
            throw new ValidationException(['slug' => 'Cette adresse est déjà utilisée.']);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM site_pages WHERE retired_at IS NULL') >= self::MAX_PAGES) {
            throw new ValidationException(['label' => 'Nombre maximal de pages atteint.']);
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('site_pages', ['uuid' => $uuid, 'slug' => $slug, 'label' => $label, 'banner_photo' => $photo === '' ? null : $photo, 'banner_intro' => $intro === '' ? null : $intro, 'is_system' => 0, 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('site.page_created', $actor->id, 'site_page', $uuid, null, ['slug' => $slug], null, $request);
        if ($addToMenu && $actor->can('site.manage')) {
            $this->addItem($actor, 'PAGE', $slug, $label, '', $request);
        }
        return $uuid;
    }

    public function updatePage(Actor $actor, string $uuid, string $label, string $photo, string $intro, Request $request): void
    {
        $this->need($actor, 'site.edit');
        $p = $this->page($actor, $uuid);
        $label = $this->validateLabel($label, 100);
        [$photo, $intro] = $this->validateBanner($photo, $intro);
        $this->db->update('site_pages', ['label' => $label, 'banner_photo' => $photo === '' ? null : $photo, 'banner_intro' => $intro === '' ? null : $intro, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $p['id']]);
        $this->audit->log('site.page_updated', $actor->id, 'site_page', $uuid, null, null, null, $request);
    }

    /** Retire une page libre : elle disparaît des listes et du menu, son adresse reste réservée. La page doit d'abord être dépubliée (archivée). */
    public function retirePage(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'site.manage');
        $p = $this->page($actor, $uuid);
        if ((int) $p['is_system'] === 1) {
            throw new ValidationException(['page' => 'Une page du socle (accueil, présentation, programmes, admission, contact) ne se retire pas.']);
        }
        if ($this->db->one("SELECT id FROM site_content WHERE kind = 'PAGE' AND slug = ? AND status = 'PUBLIE'", [$p['slug']]) !== null) {
            throw new ValidationException(['page' => 'Cette page est publiée : archivez d\'abord son contenu publié.']);
        }
        $this->db->transaction(function () use ($p): void {
            $this->db->execute("DELETE FROM site_menu_items WHERE kind = 'PAGE' AND target = ?", [$p['slug']]);
            $this->db->update('site_pages', ['retired_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $p['id']]);
        });
        $this->audit->log('site.page_retired', $actor->id, 'site_page', $uuid, null, ['slug' => $p['slug']], null, $request);
    }

    // ---------- menu ----------

    /**
     * Menu pour l'administration : racines et leurs entrées, ordre d'affichage.
     * @return list<array<string,mixed>> chaque racine porte `children`
     */
    public function menuTree(Actor $actor): array
    {
        $this->need($actor, 'site.manage');
        return $this->tree($this->db->all('SELECT m.*, (SELECT uuid FROM site_menu_items p WHERE p.id = m.parent_id) AS parent_uuid FROM site_menu_items m ORDER BY m.position, m.id'));
    }

    /** @param list<array<string,mixed>> $rows @return list<array<string,mixed>> */
    private function tree(array $rows): array
    {
        $roots = [];
        $kids = [];
        foreach ($rows as $r) {
            if ($r['parent_id'] === null) {
                $roots[] = $r + ['children' => []];
            } else {
                $kids[(int) $r['parent_id']][] = $r;
            }
        }
        foreach ($roots as &$r) {
            $r['children'] = $kids[(int) $r['id']] ?? [];
        }
        return $roots;
    }

    /** @return list<array{uuid:string,label:string}> rubriques existantes (parents possibles) */
    public function groups(Actor $actor): array
    {
        $this->need($actor, 'site.manage');
        return $this->db->all("SELECT uuid, label FROM site_menu_items WHERE kind = 'GROUP' ORDER BY position, id");
    }

    /**
     * Menu tel que les visiteurs le voient : entrées masquées, pages non publiées, antennes absentes et rubriques vides écartées.
     * @param list<string> $liveSlugs pages publiées
     * @return list<array{label:string,url:?string,children:list<array{label:string,url:string}>}>
     */
    public function publicMenu(array $liveSlugs, bool $hasAntennes): array
    {
        $resolve = static function (array $m) use ($liveSlugs, $hasAntennes): ?string {
            if ($m['kind'] === 'PAGE') {
                return in_array($m['target'], $liveSlugs, true) ? '/site/pages/' . $m['target'] : null;
            }
            if ($m['kind'] === 'SYSTEM' && isset(self::SYSTEM_ITEMS[$m['target']])) {
                return $m['target'] === 'antennes' && !$hasAntennes ? null : self::SYSTEM_ITEMS[$m['target']][1];
            }
            return null;
        };
        $rows = $this->db->all('SELECT m.id, m.parent_id, m.kind, m.target, m.label FROM site_menu_items m WHERE m.is_visible = 1 ORDER BY m.position, m.id');
        $out = [];
        $kids = [];
        foreach ($rows as $r) {
            if ($r['parent_id'] !== null && ($u = $resolve($r)) !== null) {
                $kids[(int) $r['parent_id']][] = ['label' => (string) $r['label'], 'url' => $u];
            }
        }
        foreach ($rows as $r) {
            if ($r['parent_id'] !== null) {
                continue;
            }
            if ($r['kind'] === 'GROUP') {
                if (($kids[(int) $r['id']] ?? []) !== []) {
                    $out[] = ['label' => (string) $r['label'], 'url' => null, 'children' => $kids[(int) $r['id']]];
                }
            } elseif (($u = $resolve($r)) !== null) {
                $out[] = ['label' => (string) $r['label'], 'url' => $u, 'children' => []];
            }
        }
        return $out;
    }

    private function item(string $uuid): array
    {
        $m = $this->db->one('SELECT * FROM site_menu_items WHERE uuid = ?', [$uuid]);
        if ($m === null) {
            throw HttpException::notFound();
        }
        return $m;
    }

    private function nextPosition(?int $parentId): int
    {
        $max = $parentId === null
            ? $this->db->value('SELECT MAX(position) FROM site_menu_items WHERE parent_id IS NULL')
            : $this->db->value('SELECT MAX(position) FROM site_menu_items WHERE parent_id = ?', [$parentId]);
        return (int) $max + 1;
    }

    /** Une rubrique parente doit être une rubrique (GROUP) de premier niveau. */
    private function parentId(string $parentUuid, string $kind): ?int
    {
        if ($parentUuid === '') {
            return null;
        }
        if ($kind === 'GROUP') {
            throw new ValidationException(['parent' => 'Une rubrique ne se place pas dans une autre rubrique.']);
        }
        $p = $this->db->one("SELECT id FROM site_menu_items WHERE uuid = ? AND kind = 'GROUP'", [$parentUuid]);
        if ($p === null) {
            throw new ValidationException(['parent' => 'Rubrique inconnue.']);
        }
        return (int) $p['id'];
    }

    /** @return string uuid */
    public function addItem(Actor $actor, string $kind, string $target, string $label, string $parentUuid, Request $request): string
    {
        $this->need($actor, 'site.manage');
        if (!in_array($kind, ['PAGE', 'SYSTEM', 'GROUP'], true)) {
            throw new ValidationException(['kind' => 'Type d\'entrée invalide.']);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM site_menu_items') >= self::MAX_MENU_ITEMS) {
            throw new ValidationException(['label' => 'Nombre maximal d\'entrées de menu atteint.']);
        }
        $target = trim($target);
        if ($kind === 'PAGE') {
            if ($target === 'accueil' || $this->pageInfo($target) === null) {
                throw new ValidationException(['target' => 'Page inconnue (l\'accueil se place avec l\'entrée « Accueil »).']);
            }
        } elseif ($kind === 'SYSTEM') {
            if (!isset(self::SYSTEM_ITEMS[$target])) {
                throw new ValidationException(['target' => 'Destination inconnue.']);
            }
        } else {
            $target = '';
        }
        if ($kind !== 'GROUP' && $this->db->one('SELECT id FROM site_menu_items WHERE kind = ? AND target = ?', [$kind, $target]) !== null) {
            throw new ValidationException(['target' => 'Cette destination est déjà dans le menu.']);
        }
        $label = $this->validateLabel($label, 60);
        $parent = $this->parentId($parentUuid, $kind);
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('site_menu_items', ['uuid' => $uuid, 'parent_id' => $parent, 'kind' => $kind, 'target' => $kind === 'GROUP' ? null : $target, 'label' => $label, 'position' => $this->nextPosition($parent), 'is_visible' => 1, 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('site.menu_item_added', $actor->id, 'site_menu_item', $uuid, null, ['kind' => $kind, 'target' => $target], null, $request);
        return $uuid;
    }

    public function updateItem(Actor $actor, string $uuid, string $label, bool $visible, string $parentUuid, Request $request): void
    {
        $this->need($actor, 'site.manage');
        $m = $this->item($uuid);
        $label = $this->validateLabel($label, 60);
        $parent = $this->parentId($parentUuid, (string) $m['kind']);
        $data = ['label' => $label, 'is_visible' => $visible ? 1 : 0, 'updated_at' => gmdate('Y-m-d H:i:s')];
        if ($parent !== ($m['parent_id'] === null ? null : (int) $m['parent_id'])) {
            $data['parent_id'] = $parent;
            $data['position'] = $this->nextPosition($parent);
        }
        $this->db->update('site_menu_items', $data, ['id' => $m['id']]);
        $this->audit->log('site.menu_item_updated', $actor->id, 'site_menu_item', $uuid, null, ['visible' => $visible], null, $request);
    }

    /** Monte ou descend une entrée parmi ses voisines (même rubrique). */
    public function moveItem(Actor $actor, string $uuid, string $direction, Request $request): void
    {
        $this->need($actor, 'site.manage');
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new ValidationException(['direction' => 'Direction invalide.']);
        }
        $m = $this->item($uuid);
        $this->db->transaction(function () use ($m, $direction): void {
            $siblings = $m['parent_id'] === null
                ? $this->db->all('SELECT id FROM site_menu_items WHERE parent_id IS NULL ORDER BY position, id')
                : $this->db->all('SELECT id FROM site_menu_items WHERE parent_id = ? ORDER BY position, id', [$m['parent_id']]);
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $siblings);
            $i = array_search((int) $m['id'], $ids, true);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($i === false || $j < 0 || $j >= count($ids)) {
                return;
            }
            [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
            foreach ($ids as $pos => $id) { // renumérote : aucune égalité de position possible
                $this->db->execute('UPDATE site_menu_items SET position = ? WHERE id = ?', [$pos + 1, $id]);
            }
        });
        $this->audit->log('site.menu_item_moved', $actor->id, 'site_menu_item', $uuid, null, ['direction' => $direction], null, $request);
    }

    /** Supprime une entrée (et, pour une rubrique, les entrées qu'elle contient). Ne supprime jamais une page : seulement son lien dans le menu. */
    public function deleteItem(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'site.manage');
        $m = $this->item($uuid);
        $this->db->transaction(function () use ($m): void {
            $this->db->execute('DELETE FROM site_menu_items WHERE parent_id = ?', [$m['id']]);
            $this->db->execute('DELETE FROM site_menu_items WHERE id = ?', [$m['id']]);
        });
        $this->audit->log('site.menu_item_deleted', $actor->id, 'site_menu_item', $uuid, null, ['kind' => $m['kind'], 'target' => $m['target']], null, $request);
    }

    /**
     * Remplace tout le menu par la structure donnée. Les pages libres qui figuraient dans l'ancien menu et sont absentes de la nouvelle
     * structure sont ajoutées à la fin (rien n'est perdu). @param list<array<int,mixed>> $structure @return int nombre d'entrées créées
     */
    public function replaceMenu(Actor $actor, array $structure, Request $request): int
    {
        $this->need($actor, 'site.manage');
        $wanted = [];
        foreach ($structure as $e) {
            foreach ([$e, ...($e[3] ?? [])] as $x) {
                $wanted[$x[0] . ':' . $x[1]] = true;
            }
        }
        $extra = [];
        foreach ($this->db->all("SELECT kind, target, label FROM site_menu_items WHERE kind <> 'GROUP' ORDER BY position, id") as $m) {
            if (!isset($wanted[$m['kind'] . ':' . $m['target']])) {
                $extra[] = [(string) $m['kind'], (string) $m['target'], (string) $m['label']];
            }
        }
        $this->db->transaction(function (): void {
            $this->db->execute('DELETE FROM site_menu_items WHERE parent_id IS NOT NULL');
            $this->db->execute('DELETE FROM site_menu_items');
        });
        $n = 0;
        foreach ([...$structure, ...$extra] as $e) {
            $uuid = $this->addItem($actor, $e[0], $e[1], $e[2], '', $request);
            $n++;
            foreach ($e[3] ?? [] as $c) {
                $this->addItem($actor, $c[0], $c[1], $c[2], $uuid, $request);
                $n++;
            }
        }
        $this->audit->log('site.menu_replaced', $actor->id, 'site', 'menu', null, ['items' => $n], null, $request);
        return $n;
    }
}
