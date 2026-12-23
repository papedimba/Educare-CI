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
 * Contenus du site public : pages (socle et pages libres, voir SiteCmsService) et actualités. Texte brut uniquement (aucun HTML, aucune image téléversée) ; une version publiée
 * l'est par une personne différente de son auteur ; une seule version publiée par page. Désactivé par défaut (`site.enabled`).
 */
final class SiteService
{
    public function __construct(private readonly Database $db, private readonly AuditLogger $audit)
    {
    }

    private function need(Actor $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw HttpException::forbidden();
        }
    }

    // ---------- réglages ----------

    public function enabled(): bool
    {
        return $this->setting('site.enabled', '0') === '1';
    }

    /** Réseaux sociaux : clé => [libellé, domaines autorisés]. Les liens se saisissent dans les réglages ; vides tant qu'ils ne sont pas fournis. */
    public const SOCIAL = [
        'facebook' => ['Facebook', ['facebook.com', 'fb.com']],
        'youtube' => ['YouTube', ['youtube.com', 'youtu.be']],
        'linkedin' => ['LinkedIn', ['linkedin.com']],
        'instagram' => ['Instagram', ['instagram.com']],
    ];

    /** @return array<string,string> clé => adresse https (chaîne vide si non renseignée) */
    public function socialLinks(): array
    {
        $out = [];
        foreach (array_keys(self::SOCIAL) as $k) {
            $out[$k] = $this->setting('site.social.' . $k, '');
        }
        return $out;
    }

    /**
     * Coordonnées et chiffres affichés par le site : valeurs saisies dans les réglages, à défaut valeurs provisoires de `_identity.php`.
     * Une valeur saisie vide masque l'élément. @return array<string,mixed>
     */
    /** Réglages du carrousel de l'accueil : [défaut, minimum, maximum]. */
    public const CAROUSEL = ['autoplay' => [1, 0, 1], 'interval' => [7, 3, 30], 'news' => [5, 0, 8], 'fade' => [1, 0, 1], 'arrows' => [1, 0, 1], 'hover' => [1, 0, 1], 'quote' => [1, 0, 1]];

    /** @return array<string,int> */
    public function carousel(): array
    {
        $c = [];
        foreach (self::CAROUSEL as $k => [$default, $min, $max]) {
            $c[$k] = max($min, min($max, (int) $this->setting('site.carousel.' . $k, (string) $default)));
        }
        return $c;
    }

    /** Champs de la première diapositive : longueur maximale. */
    private const HERO = ['title' => 90, 'lead' => 240, 'photo' => 60, 'btn1_label' => 30, 'btn1_link' => 120, 'btn2_label' => 30, 'btn2_link' => 120, 'quote' => 40];

    public function identity(): array
    {
        $id = require dirname(__DIR__, 3) . '/resources/views/site/_identity.php';
        foreach (['address', 'phone', 'email', 'gps'] as $k) {
            $id[$k] = $this->setting('site.identity.' . $k, (string) $id[$k]);
        }
        foreach ($id['figures'] as $i => [$ico, $num, $label]) {
            $id['figures'][$i] = [$ico, $this->setting("site.identity.figure.$i.num", (string) $num), $this->setting("site.identity.figure.$i.label", (string) $label)];
        }
        $id['about']['title'] = $this->setting('site.identity.about.title', $id['about']['title']);
        $id['about']['photo'] = $this->setting('site.identity.about.photo', $id['about']['photo']);
        foreach ($id['about']['mission'] as $i => [$head, $text]) {
            $id['about']['mission'][$i] = [$this->setting("site.identity.about.mission.$i.title", $head), $this->setting("site.identity.about.mission.$i.text", $text)];
        }
        foreach ($id['figures_title'] as $i => $line) {
            $id['figures_title'][$i] = $this->setting("site.identity.figures_title.$i", $line);
        }
        $id['about'] += $this->aboutImage($id['about']['photo']);
        foreach (self::HERO as $k => $max) {
            $id['hero'][$k] = $this->setting('site.identity.hero.' . $k, $id['hero'][$k]);
        }
        $id['hero'] += $this->aboutImage($id['hero']['photo']);
        return $id;
    }

    /** Destinations proposées pour les boutons : adresse => libellé. @return array<string,string> */
    private function linkChoices(): array
    {
        $out = [];
        foreach (SiteCmsService::SYSTEM_ITEMS as [$label, $url]) {
            $out[$url] = $label;
        }
        foreach ($this->db->all('SELECT slug, label FROM site_pages ORDER BY label') as $p) {
            if ($p['slug'] !== 'accueil') {
                $out['/site/pages/' . $p['slug']] = 'Page : ' . $p['label'];
            }
        }
        return $out;
    }

    /** @return array{src:?string,alt:string} image de la section « À propos » (bibliothèque ou image téléversée) */
    private function aboutImage(string $key): array
    {
        if (str_starts_with($key, 'media:')) {
            $alt = $this->db->value('SELECT alt_text FROM site_media WHERE uuid = ? AND retired_at IS NULL', [substr($key, 6)]);
            return $alt === null ? ['src' => null, 'alt' => ''] : ['src' => '/site/media/' . substr($key, 6), 'alt' => (string) $alt];
        }
        return isset(SiteCmsService::PHOTOS[$key])
            ? ['src' => '/site/photo/' . $key, 'alt' => $this->replacedAlt($key) ?? SiteCmsService::PHOTOS[$key][1]]
            : ['src' => null, 'alt' => ''];
    }

    private function replacedAlt(string $key): ?string
    {
        $v = $this->db->value('SELECT m.alt_text FROM settings s JOIN site_media m ON m.uuid = s.setting_value AND m.retired_at IS NULL WHERE s.antenne_id IS NULL AND s.setting_key = ?', ['site.photo.' . $key]);
        return $v === null ? null : (string) $v;
    }

    /** @return array{0:float,1:float}|null latitude et longitude lues dans « 5.12, -4.02 » */
    public static function coordinates(string $gps): ?array
    {
        if (preg_match('/^(-?\d{1,2}(?:\.\d{1,8})?)\s*[,; ]\s*(-?\d{1,3}(?:\.\d{1,8})?)$/', trim($gps), $m) !== 1) {
            return null;
        }
        [$lat, $lon] = [(float) $m[1], (float) $m[2]];
        return abs($lat) <= 85 && abs($lon) <= 180 ? [$lat, $lon] : null;
    }

    /** Règle des quatre yeux : désactivée par décision de la direction (une seule personne gère le site), réactivable. */
    public function fourEyes(): bool
    {
        return $this->setting('site.four_eyes', '0') === '1';
    }

    public function setting(string $key, string $default): string
    {
        $v = $this->db->value('SELECT setting_value FROM settings WHERE antenne_id IS NULL AND setting_key = ?', [$key]);
        return $v === null ? $default : (string) $v;
    }

    private function setSetting(string $key, string $value): void
    {
        $now = gmdate('Y-m-d H:i:s');
        if ($this->db->value('SELECT id FROM settings WHERE antenne_id IS NULL AND setting_key = ?', [$key]) !== null) {
            $this->db->execute('UPDATE settings SET setting_value = ?, updated_at = ? WHERE antenne_id IS NULL AND setting_key = ?', [$value, $now, $key]);
        } else {
            $this->db->insert('settings', ['antenne_id' => null, 'setting_key' => $key, 'setting_value' => $value, 'updated_at' => $now]);
        }
    }

    /** @return array{enabled:bool,retention:int,antennes:list<array<string,mixed>>} */
    public function settings(Actor $actor): array
    {
        $this->need($actor, 'site.manage');
        return [
            'carousel' => $this->carousel(), 'links' => $this->linkChoices(),
            'enabled' => $this->enabled(), 'retention' => (int) $this->setting('site.request_retention_months', '12'), 'fourEyes' => $this->fourEyes(), 'identity' => $this->identity(), 'social' => $this->socialLinks(),
            'photos' => SiteCmsService::PHOTOS, 'media' => $this->db->all('SELECT uuid, title FROM site_media WHERE retired_at IS NULL ORDER BY title LIMIT 300'),
            'antennes' => $this->db->all('SELECT uuid, name, address, phone, public_listed FROM antennes WHERE is_active = 1 ORDER BY name'),
        ];
    }

    /** @param list<string> $listedAntennes uuid des antennes affichées publiquement */
    public function saveSettings(Actor $actor, bool $enabled, int $retention, array $listedAntennes, Request $request, ?bool $fourEyes = null, ?array $social = null, ?array $identity = null, ?array $carousel = null): void
    {
        $this->need($actor, 'site.manage');
        if ($retention < 1 || $retention > 60) {
            throw new ValidationException(['retention' => 'Conservation des demandes : 1 à 60 mois.']);
        }
        if ($enabled && $this->db->one("SELECT id FROM site_content WHERE status = 'PUBLIE' LIMIT 1") === null) {
            throw new ValidationException(['enabled' => 'Publiez au moins une page avant d\'activer le site.']);
        }
        $links = [];
        $errors = [];
        foreach ($social ?? [] as $k => $url) {
            $url = trim((string) $url);
            if (!isset(self::SOCIAL[$k])) {
                continue;
            }
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $ok = $url === '' || (strlen($url) <= 200 && preg_match('#^https://[^\s<>"\']+$#', $url) === 1 && parse_url($url, PHP_URL_USER) === null
                && array_filter(self::SOCIAL[$k][1], static fn (string $d): bool => $host === $d || str_ends_with($host, '.' . $d)) !== []);
            if (!$ok) {
                $errors['social_' . $k] = 'Lien ' . self::SOCIAL[$k][0] . ' invalide : adresse https du site ' . self::SOCIAL[$k][1][0] . ' attendue.';
            }
            $links[$k] = $url;
        }
        $idSet = [];
        if ($identity !== null) {
            $clean = static fn (mixed $v): string => trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', is_string($v) ? $v : ''));
            foreach (['address' => 200, 'phone' => 40, 'email' => 120] as $k => $max) {
                $v = $clean($identity[$k] ?? '');
                if (mb_strlen($v) > $max) {
                    $errors['identity_' . $k] = "Champ trop long ($max caractères au plus).";
                } elseif ($k === 'email' && $v !== '' && filter_var($v, FILTER_VALIDATE_EMAIL) === false) {
                    $errors['identity_email'] = 'Adresse e-mail invalide.';
                } elseif ($k === 'phone' && $v !== '' && preg_match('/^[0-9 +().\-\/]{5,40}$/', $v) !== 1) {
                    $errors['identity_phone'] = 'Téléphone : chiffres, espaces et + ( ) . - seulement.';
                }
                $idSet['site.identity.' . $k] = $v;
            }
            if (array_key_exists('gps', $identity)) {
                $gps = $clean($identity['gps']);
                if ($gps !== '' && self::coordinates($gps) === null) {
                    $errors['identity_gps'] = 'Position GPS : « latitude, longitude » avec des points, par exemple 5.123456, -4.123456.';
                }
                $idSet['site.identity.gps'] = $gps;
            }
            if (is_array($identity['hero'] ?? null)) {
                foreach (self::HERO as $k => $max) {
                    $v = $clean($identity['hero'][$k] ?? '');
                    if (mb_strlen($v) > $max) {
                        $errors['identity_hero_' . $k] = "Première diapositive : $max caractères au plus.";
                    } elseif (str_ends_with($k, '_link') && $v !== '' && preg_match('#^/site(/[a-z0-9-]+)*$#', $v) !== 1) {
                        $errors['identity_hero_' . $k] = 'Bouton : choisissez une page du site.';
                    } elseif ($k === 'title' && $v === '') {
                        $errors['identity_hero_title'] = 'Le titre de la première diapositive est obligatoire.';
                    } elseif ($k === 'photo' && $v !== '' && $this->aboutImage($v)['src'] === null) {
                        $errors['identity_hero_photo'] = 'Photo inconnue ou retirée.';
                    }
                    $idSet['site.identity.hero.' . $k] = $v;
                }
            }
            $about = is_array($identity['about'] ?? null) ? $identity['about'] : null;
            if ($about !== null) {
                $title = $clean($about['title'] ?? '');
                $photo = $clean($about['photo'] ?? '');
                if (mb_strlen($title) > 60) {
                    $errors['identity_about'] = 'Titre de la section « À propos » : 60 caractères au plus.';
                }
                if ($photo !== '' && $this->aboutImage($photo)['src'] === null) {
                    $errors['identity_about_photo'] = 'Photo inconnue ou retirée.';
                }
                $idSet['site.identity.about.title'] = $title;
                $idSet['site.identity.about.photo'] = $photo;
                foreach ([0, 1, 2] as $i) {
                    $head = $clean($about['mission'][$i]['title'] ?? '');
                    $text = $clean($about['mission'][$i]['text'] ?? '');
                    if (mb_strlen($head) > 40 || mb_strlen($text) > 120) {
                        $errors['identity_mission'] = 'Encadré : titre 40 caractères au plus, texte 120 au plus.';
                    }
                    $idSet["site.identity.about.mission.$i.title"] = $head;
                    $idSet["site.identity.about.mission.$i.text"] = $text;
                }
            }
            foreach ((array) ($identity['figures_title'] ?? []) as $i => $line) {
                if ((int) $i < 0 || (int) $i > 1) {
                    continue;
                }
                $line = $clean($line);
                if (mb_strlen($line) > 40) {
                    $errors['identity_figures_title'] = 'Titre de la bande : 40 caractères au plus par ligne.';
                }
                $idSet['site.identity.figures_title.' . (int) $i] = $line;
            }
            foreach ((array) ($identity['figures'] ?? []) as $i => $f) {
                $i = (int) $i;
                if ($i < 0 || $i > 3 || !is_array($f)) {
                    continue;
                }
                $num = $clean($f['num'] ?? '');
                $lab = $clean($f['label'] ?? '');
                if (mb_strlen($num) > 20 || mb_strlen($lab) > 40) {
                    $errors['identity_figures'] = 'Chiffre : 20 caractères au plus ; libellé : 40 au plus.';
                }
                $idSet["site.identity.figure.$i.num"] = $num;
                $idSet["site.identity.figure.$i.label"] = $lab;
            }
        }
        foreach ($carousel === null ? [] : self::CAROUSEL as $k => [$default, $min, $max]) {
            $v = (string) ($carousel[$k] ?? ($max === 1 ? '0' : $default));
            if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
                $errors['carousel_' . $k] = "Carrousel : valeur attendue entre $min et $max.";
                continue;
            }
            $idSet['site.carousel.' . $k] = (string) (int) $v;
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        $before = ['enabled' => $this->enabled(), 'retention' => (int) $this->setting('site.request_retention_months', '12'), 'four_eyes' => $this->fourEyes()];
        $this->db->transaction(function () use ($enabled, $retention, $listedAntennes, $fourEyes, $links, $idSet): void {
            foreach ($idSet as $k => $v) {
                $this->setSetting($k, $v);
            }
            foreach ($links as $k => $url) {
                $this->setSetting('site.social.' . $k, $url);
            }
            if ($fourEyes !== null) {
                $this->setSetting('site.four_eyes', $fourEyes ? '1' : '0');
            }
            $this->setSetting('site.enabled', $enabled ? '1' : '0');
            $this->setSetting('site.request_retention_months', (string) $retention);
            $this->db->execute('UPDATE antennes SET public_listed = 0');
            foreach ($listedAntennes as $u) {
                $this->db->execute('UPDATE antennes SET public_listed = 1 WHERE uuid = ? AND is_active = 1', [(string) $u]);
            }
        });
        $this->audit->log('site.settings_changed', $actor->id, 'site', 'settings', $before, ['enabled' => $enabled, 'retention' => $retention, 'antennes' => count($listedAntennes), 'four_eyes' => $this->fourEyes(), 'identity_changed' => $idSet !== [], 'social' => array_keys(array_filter($links))], null, $request);
    }

    // ---------- lecture publique ----------

    /** @return array<string,mixed>|null */
    public function livePage(string $slug): ?array
    {
        return $this->db->one("SELECT slug, title, body, published_at FROM site_content WHERE kind = 'PAGE' AND status = 'PUBLIE' AND live_key = ?", [$slug]);
    }

    /** @return list<string> slugs des pages publiées */
    public function liveSlugs(): array
    {
        return array_map(static fn (array $r): string => (string) $r['slug'], $this->db->all("SELECT slug FROM site_content WHERE kind = 'PAGE' AND status = 'PUBLIE'"));
    }

    private const NEWS_COVER = "SELECT c.slug, c.title, c.summary, c.body, c.cover_photo, c.published_at, m.alt_text AS media_alt FROM site_content c
        LEFT JOIN site_media m ON CONCAT('media:', m.uuid) = c.cover_photo AND m.retired_at IS NULL WHERE c.kind = 'NEWS' AND c.status = 'PUBLIE'";

    /** Adresse et texte alternatif de l'image de couverture (bibliothèque ou image téléversée), ou null. @param array<string,mixed> $row @return array<string,mixed> */
    private function withCover(array $row): array
    {
        $key = (string) ($row['cover_photo'] ?? '');
        // sans résumé saisi, le début du texte en tient lieu
        if ((string) ($row['summary'] ?? '') === '') {
            $row['summary'] = plain_excerpt((string) ($row['body'] ?? ''), 160);
        }
        $row['cover_src'] = null;
        $row['cover_alt'] = '';
        if (str_starts_with($key, 'media:') && (string) ($row['media_alt'] ?? '') !== '') {
            [$row['cover_src'], $row['cover_alt']] = ['/site/media/' . substr($key, 6), (string) $row['media_alt']];
        } elseif (isset(SiteCmsService::PHOTOS[$key])) {
            [$row['cover_src'], $row['cover_alt']] = ['/site/photo/' . $key, $this->replacedAlt($key) ?? SiteCmsService::PHOTOS[$key][1]];
        }
        return $row;
    }

    /** @return list<array<string,mixed>> */
    public function liveNews(int $limit = 20): array
    {
        return array_map(fn (array $r): array => $this->withCover($r), $this->db->all(self::NEWS_COVER . ' ORDER BY c.published_at DESC LIMIT ' . max(1, min(100, $limit))));
    }

    /** Une page d'actualités publiées (les plus récentes d'abord). @return array{items:list<array<string,mixed>>,page:int,pages:int,total:int} */
    public function liveNewsPage(int $page, int $perPage = 9): array
    {
        $perPage = max(1, min(50, $perPage));
        $total = (int) $this->db->value("SELECT COUNT(*) FROM site_content WHERE kind = 'NEWS' AND status = 'PUBLIE'");
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($pages, $page));
        $rows = $this->db->all(self::NEWS_COVER . ' ORDER BY c.published_at DESC, c.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
        return ['items' => array_map(fn (array $r): array => $this->withCover($r), $rows), 'page' => $page, 'pages' => $pages, 'total' => $total];
    }

    /** @return array<string,mixed>|null */
    public function liveNewsItem(string $slug): ?array
    {
        $r = $this->db->one(self::NEWS_COVER . ' AND c.live_key = ?', [$slug]);
        return $r === null ? null : $this->withCover($r);
    }

    private function validateCover(string $kind, string $cover): ?string
    {
        $cover = trim($cover);
        if ($kind !== 'NEWS' || $cover === '') {
            return null;
        }
        if (str_starts_with($cover, 'media:')) {
            if ($this->db->one('SELECT id FROM site_media WHERE uuid = ? AND retired_at IS NULL', [substr($cover, 6)]) === null) {
                throw new ValidationException(['cover' => 'Image de couverture inconnue ou retirée.']);
            }
        } elseif (!isset(SiteCmsService::PHOTOS[$cover])) {
            throw new ValidationException(['cover' => 'Image de couverture inconnue.']);
        }
        return $cover;
    }

    /** @return list<array<string,mixed>> */
    public function publicAntennes(): array
    {
        return $this->db->all('SELECT uuid, name, address, phone FROM antennes WHERE is_active = 1 AND public_listed = 1 ORDER BY is_headquarters DESC, name');
    }

    // ---------- rédaction et publication ----------

    /** @return list<array<string,mixed>> */
    public function contents(Actor $actor, bool $history = false): array
    {
        if (!$actor->can('site.edit') && !$actor->can('site.publish')) {
            throw HttpException::forbidden();
        }
        return $this->db->all("SELECT c.uuid, c.kind, c.slug, c.title, c.status, c.published_at, c.updated_at, u.display_name AS author FROM site_content c JOIN users u ON u.id = c.created_by" . ($history ? '' : " WHERE c.status <> 'ARCHIVE'") . " ORDER BY c.kind, c.status = 'BROUILLON' DESC, c.updated_at DESC LIMIT 300");
    }

    /** @return array<string,mixed> */
    public function content(Actor $actor, string $uuid): array
    {
        if (!$actor->can('site.edit') && !$actor->can('site.publish')) {
            throw HttpException::forbidden();
        }
        $c = $this->db->one('SELECT c.*, a.display_name AS author, p.display_name AS publisher FROM site_content c JOIN users a ON a.id = c.created_by LEFT JOIN users p ON p.id = c.published_by WHERE c.uuid = ?', [$uuid]);
        if ($c === null) {
            throw HttpException::notFound();
        }
        return $c;
    }

    private static function slugify(string $title): string
    {
        $t = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', mb_strtolower($title)) ?: 'actualite';
        $t = trim((string) preg_replace('/[^a-z0-9]+/', '-', $t), '-');
        return substr($t === '' ? 'actualite' : $t, 0, 80);
    }

    /** @return array{0:string,1:string,2:string,3:string} titre, résumé, corps */
    private function validate(string $kind, string $title, string $summary, string $body): array
    {
        $title = trim($title);
        $summary = trim($summary);
        $body = str_replace("\r\n", "\n", trim($body));
        $e = [];
        if (mb_strlen($title) < 3 || mb_strlen($title) > 150) {
            $e['title'] = 'Titre de 3 à 150 caractères.';
        }
        if (mb_strlen($summary) > 300) {
            $e['summary'] = 'Résumé : 300 caractères maximum.';
        }
        if (mb_strlen($body) < 10 || mb_strlen($body) > 20000) {
            $e['body'] = 'Texte de 10 à 20 000 caractères (texte brut, sans HTML).';
        }
        $cited = SiteMediaService::referenced($body);
        if ($cited !== []) {
            $in = implode(',', array_fill(0, count($cited), '?'));
            if ((int) $this->db->value("SELECT COUNT(*) FROM site_media WHERE retired_at IS NULL AND uuid IN ($in)", $cited) !== count($cited)) {
                $e['body'] = 'Une image citée dans le texte n\'existe pas ou a été retirée.';
            }
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        return [$title, $summary, $body, $kind];
    }

    /** Nouveau brouillon (page fixe ou actualité). @return string uuid */
    public function create(Actor $actor, string $kind, string $slug, string $title, string $summary, string $body, Request $request, string $cover = ''): string
    {
        $this->need($actor, 'site.edit');
        if ($kind === 'PAGE') {
            if ($this->db->one('SELECT id FROM site_pages WHERE slug = ? AND retired_at IS NULL', [$slug]) === null) {
                throw new ValidationException(['slug' => 'Page inconnue.']);
            }
            if ($this->db->one("SELECT id FROM site_content WHERE kind = 'PAGE' AND slug = ? AND status = 'BROUILLON'", [$slug]) !== null) {
                throw new ValidationException(['slug' => 'Un brouillon existe déjà pour cette page.']);
            }
        } elseif ($kind !== 'NEWS') {
            throw new ValidationException(['kind' => 'Type invalide.']);
        }
        [$title, $summary, $body] = $this->validate($kind, $title, $summary, $body);
        $coverKey = $this->validateCover($kind, $cover);
        if ($kind === 'NEWS') {
            $slug = self::slugify($title) . '-' . bin2hex(random_bytes(3));
        }
        $uuid = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('site_content', ['uuid' => $uuid, 'kind' => $kind, 'slug' => $slug, 'title' => $title, 'summary' => $summary === '' ? null : $summary, 'cover_photo' => $coverKey, 'body' => $body, 'status' => 'BROUILLON', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('site.content_created', $actor->id, 'site_content', $uuid, null, ['kind' => $kind, 'slug' => $slug], null, $request);
        return $uuid;
    }

    public function update(Actor $actor, string $uuid, string $title, string $summary, string $body, Request $request, string $cover = ''): void
    {
        $this->need($actor, 'site.edit');
        $c = $this->content($actor, $uuid);
        if ($c['status'] !== 'BROUILLON') {
            throw new ValidationException(['status' => 'Seul un brouillon se modifie : créez une nouvelle version.']);
        }
        [$title, $summary, $body] = $this->validate((string) $c['kind'], $title, $summary, $body);
        $coverKey = $this->validateCover((string) $c['kind'], $cover);
        $this->db->update('site_content', ['title' => $title, 'summary' => $summary === '' ? null : $summary, 'cover_photo' => $coverKey, 'body' => $body, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $c['id']]);
        $this->audit->log('site.content_updated', $actor->id, 'site_content', $uuid, null, null, null, $request);
    }

    /** Copie une version publiée ou archivée en nouveau brouillon (l'auteur devient l'utilisateur courant). @return string uuid */
    public function newVersion(Actor $actor, string $uuid, Request $request): string
    {
        $this->need($actor, 'site.edit');
        $c = $this->content($actor, $uuid);
        if ($c['status'] === 'BROUILLON') {
            throw new ValidationException(['status' => 'Déjà un brouillon.']);
        }
        if ($c['kind'] === 'PAGE' && $this->db->one('SELECT id FROM site_pages WHERE slug = ? AND retired_at IS NULL', [$c['slug']]) === null) {
            throw new ValidationException(['slug' => 'Cette page a été retirée du site.']);
        }
        if ($this->draftOf($c) !== null) {
            throw new ValidationException(['slug' => 'Un brouillon existe déjà pour ce contenu.']);
        }
        $new = Uuid::v4();
        $now = gmdate('Y-m-d H:i:s');
        $slug = $c['slug'];
        $this->db->insert('site_content', ['uuid' => $new, 'kind' => $c['kind'], 'slug' => $slug, 'title' => $c['title'], 'summary' => $c['summary'], 'cover_photo' => $c['cover_photo'], 'body' => $c['body'], 'status' => 'BROUILLON', 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
        $this->audit->log('site.content_new_version', $actor->id, 'site_content', $new, null, ['from' => $uuid], null, $request);
        return $new;
    }

    /** @param array<string,mixed> $c @return string|null uuid du brouillon en cours pour la même adresse */
    private function draftOf(array $c): ?string
    {
        $u = $this->db->value("SELECT uuid FROM site_content WHERE kind = ? AND slug = ? AND status = 'BROUILLON' LIMIT 1", [$c['kind'], $c['slug']]);
        return $u === null ? null : (string) $u;
    }

    /** Publie un brouillon immédiatement (l'auteur peut publier son propre texte). */
    public function publish(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'site.publish');
        $c = $this->content($actor, $uuid);
        if ($c['status'] !== 'BROUILLON') {
            throw new ValidationException(['status' => 'Seul un brouillon se publie.']);
        }
        $self = (int) $c['created_by'] === $actor->id;
        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function () use ($c, $actor, $now, $self): void {
            // une actualité mise à jour garde sa date de première publication (et donc sa place dans la liste)
            $since = $c['kind'] === 'NEWS' ? $this->db->value("SELECT published_at FROM site_content WHERE kind = 'NEWS' AND slug = ? AND status = 'PUBLIE'", [$c['slug']]) : null;
            $this->db->execute("UPDATE site_content SET status = 'ARCHIVE', live_key = NULL, updated_at = ? WHERE kind = ? AND slug = ? AND status = 'PUBLIE'", [$now, $c['kind'], $c['slug']]);
            $this->db->update('site_content', ['status' => 'PUBLIE', 'live_key' => $c['slug'], 'published_by' => $actor->id, 'published_at' => $since ?? $now, 'self_published' => $self ? 1 : 0, 'updated_at' => $now], ['id' => $c['id']]);
        });
        $this->audit->log('site.content_published', $actor->id, 'site_content', $uuid, null, ['slug' => $c['slug'], 'self_published' => $self], null, $request);
    }

    /** Création en une étape : crée le contenu et, si demandé, le met en ligne. @return string uuid */
    public function createAndMaybePublish(Actor $actor, string $kind, string $slug, string $title, string $summary, string $body, Request $request, string $cover, bool $publish): string
    {
        if ($publish) {
            $this->need($actor, 'site.publish');
        }
        $uuid = $this->create($actor, $kind, $slug, $title, $summary, $body, $request, $cover);
        if ($publish) {
            $this->publish($actor, $uuid, $request);
        }
        return $uuid;
    }

    /** Modification en une étape, comme dans un CMS : un contenu en ligne est modifié directement (nouvelle version créée et publiée). @return string uuid du contenu résultant */
    public function save(Actor $actor, string $uuid, string $title, string $summary, string $body, Request $request, string $cover, bool $publish): string
    {
        $this->need($actor, 'site.edit');
        if ($publish) {
            $this->need($actor, 'site.publish');
        }
        $c = $this->content($actor, $uuid);
        // un seul brouillon par contenu : on le reprend s'il existe déjà
        $target = $c['status'] === 'BROUILLON' ? $uuid : ($this->draftOf($c) ?? $this->newVersion($actor, $uuid, $request));
        $this->update($actor, $target, $title, $summary, $body, $request, $cover);
        if ($publish) {
            $this->publish($actor, $target, $request);
        }
        return $target;
    }

    public function archive(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'site.publish');
        $c = $this->content($actor, $uuid);
        if ($c['status'] !== 'PUBLIE') {
            throw new ValidationException(['status' => 'Seul un contenu publié s\'archive.']);
        }
        $this->db->update('site_content', ['status' => 'ARCHIVE', 'live_key' => null, 'updated_at' => gmdate('Y-m-d H:i:s')], ['id' => $c['id']]);
        $this->audit->log('site.content_archived', $actor->id, 'site_content', $uuid, null, null, null, $request);
    }
}
