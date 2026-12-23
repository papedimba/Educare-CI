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
use App\Services\UploadVerifier;

/**
 * Images du site public. Le fichier reçu n'est jamais conservé tel quel : il est décodé puis ré-encodé en JPEG
 * (GD), ce qui retire métadonnées (GPS, appareil), contenu additionnel et fichiers piégés. Stockage hors DocumentRoot,
 * nom aléatoire, diffusion par l'application. Droit `site.edit` pour téléverser, `site.manage` pour retirer.
 * Une confirmation explicite est exigée à chaque téléversement (droits sur l'image, aucun enfant identifiable sans
 * autorisation écrite des responsables légaux) : elle est consignée.
 */
final class SiteMediaService
{
    public const MAX_SIDE = 1600;
    private const MAX_PIXELS = 24000000;
    private const MAX_FILES = 300;
    private const INPUT = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit,
        private readonly UploadVerifier $uploads,
        private readonly string $dir,
        private readonly int $maxBytes,
    ) {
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

    private function path(string $uuid): string
    {
        return rtrim($this->dir, '/') . '/' . $uuid . '.jpg';
    }

    /** @return list<array<string,mixed>> images non retirées, avec leur usage */
    public function list(Actor $actor): array
    {
        $this->needAny($actor);
        $rows = $this->db->all('SELECT m.uuid, m.title, m.alt_text, m.width, m.height, m.size_bytes, m.created_at, u.display_name AS author FROM site_media m JOIN users u ON u.id = m.created_by WHERE m.retired_at IS NULL ORDER BY m.id DESC LIMIT 300');
        foreach ($rows as &$r) {
            $r['used'] = $this->usageCount((string) $r['uuid']);
        }
        return $rows;
    }

    /** Nombre d'endroits qui utilisent l'image : bandeaux de pages, textes non archivés et section « À propos ». */
    private function usageCount(string $uuid): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM site_pages WHERE retired_at IS NULL AND banner_photo = ?', ['media:' . $uuid])
            + (int) $this->db->value("SELECT COUNT(*) FROM site_content WHERE status <> 'ARCHIVE' AND (body LIKE ? OR cover_photo = ?)", ['%/site/media/' . $uuid . '%', 'media:' . $uuid])
            + (int) $this->db->value("SELECT COUNT(*) FROM settings WHERE setting_key = 'site.identity.about.photo' AND setting_value = ?", ['media:' . $uuid]);
    }

    /** @return array<string,mixed>|null */
    public function find(string $uuid): ?array
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uuid) !== 1) {
            return null;
        }
        return $this->db->one('SELECT uuid, title, alt_text, width, height FROM site_media WHERE uuid = ? AND retired_at IS NULL', [$uuid]);
    }

    /** Octets du JPEG (diffusion publique ou aperçu), null si inconnue ou retirée. */
    public function bytes(string $uuid): ?string
    {
        if ($this->find($uuid) === null) {
            return null;
        }
        $b = @file_get_contents($this->path($uuid));
        return $b === false ? null : $b;
    }

    /** @param array{name?:string,tmp_name?:string,size?:int,error?:int}|null $file @return string uuid */
    public function upload(Actor $actor, ?array $file, string $title, string $alt, bool $rightsConfirmed, Request $request): string
    {
        $this->need($actor, 'site.edit');
        $title = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $title));
        $alt = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $alt));
        $e = [];
        if (mb_strlen($title) < 2 || mb_strlen($title) > 120) {
            $e['title'] = 'Nom de l\'image : 2 à 120 caractères.';
        }
        if (mb_strlen($alt) < 3 || mb_strlen($alt) > 150) {
            $e['alt'] = 'Description de l\'image (pour les personnes malvoyantes) : 3 à 150 caractères.';
        }
        if (!$rightsConfirmed) {
            $e['rights'] = 'Confirmez que vous avez le droit de publier cette image et qu\'aucun enfant n\'y est identifiable sans autorisation écrite de ses responsables légaux.';
        }
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !isset($file['tmp_name'])) {
            $e['file'] = 'Aucun fichier reçu ou téléversement interrompu.';
        } elseif (!$this->uploads->isUploaded((string) $file['tmp_name'])) {
            throw new HttpException(400, 'Fichier non issu d\'un téléversement valide.');
        }
        if ($e !== []) {
            throw new ValidationException($e);
        }
        if ((int) $this->db->value('SELECT COUNT(*) FROM site_media WHERE retired_at IS NULL') >= self::MAX_FILES) {
            throw new ValidationException(['file' => 'Nombre maximal d\'images atteint : retirez-en avant d\'en ajouter.']);
        }
        $tmp = (string) $file['tmp_name'];
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $this->maxBytes) {
            throw new ValidationException(['file' => 'Image vide ou trop volumineuse (maximum ' . intdiv($this->maxBytes, 1048576) . ' Mo).']);
        }
        $bytes = (string) file_get_contents($tmp);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        if (!in_array($mime, self::INPUT, true) || $info === false || $info[2] === 0) {
            throw new ValidationException(['file' => 'Format non accepté (JPEG, PNG ou WebP uniquement).']);
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        if ($w < 1 || $h < 1 || $w * $h > self::MAX_PIXELS) {
            throw new ValidationException(['file' => 'Dimensions de l\'image invalides ou trop grandes.']);
        }
        $src = match ($mime) {
            'image/png' => @imagecreatefromstring($bytes),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromstring($bytes) : false,
            default => @imagecreatefromstring($bytes),
        };
        unset($bytes);
        if ($src === false) {
            throw new ValidationException(['file' => 'Image illisible ou corrompue.']);
        }
        $src = $this->orient($src, $mime === 'image/jpeg' ? $tmp : null);
        [$w, $h] = [imagesx($src), imagesy($src)];
        $scale = min(1.0, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255)); // transparence → fond blanc
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, 85);
        $jpeg = (string) ob_get_clean();
        if ($jpeg === '') {
            throw new ValidationException(['file' => 'Image non traitée.']);
        }
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Dossier des images du site inaccessible.');
        }
        $uuid = Uuid::v4();
        if (@file_put_contents($this->path($uuid), $jpeg, LOCK_EX) === false) {
            throw new \RuntimeException('Écriture de l\'image impossible.');
        }
        @chmod($this->path($uuid), 0640);
        $now = gmdate('Y-m-d H:i:s');
        $this->db->insert('site_media', [
            'uuid' => $uuid, 'title' => $title, 'alt_text' => $alt, 'width' => $nw, 'height' => $nh, 'size_bytes' => strlen($jpeg),
            'sha256' => hash('sha256', $jpeg), 'rights_confirmed_at' => $now, 'created_by' => $actor->id, 'created_at' => $now,
        ]);
        $this->audit->log('site.media_uploaded', $actor->id, 'site_media', $uuid, null, ['title' => $title, 'bytes' => strlen($jpeg), 'rights_confirmed' => true], null, $request);
        return $uuid;
    }

    /** Applique l'orientation EXIF d'une photo de téléphone (le ré-encodage retire ensuite les métadonnées). */
    private function orient(\GdImage $img, ?string $file): \GdImage
    {
        if ($file === null || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($file);
        $o = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle !== 0) {
            $rot = imagerotate($img, $angle, 0);
            if ($rot !== false) {
                return $rot;
            }
        }
        return $img;
    }

    /** Retire l'image (suppression logique ; le fichier est effacé). Refusé tant qu'elle est utilisée. */
    public function retire(Actor $actor, string $uuid, Request $request): void
    {
        $this->need($actor, 'site.manage');
        if ($this->find($uuid) === null) {
            throw HttpException::notFound();
        }
        if ($this->usageCount($uuid) > 0) {
            throw new ValidationException(['media' => 'Cette image est encore utilisée (bandeau ou texte non archivé) : remplacez-la d\'abord.']);
        }
        $this->db->execute('UPDATE site_media SET retired_at = ? WHERE uuid = ?', [gmdate('Y-m-d H:i:s'), $uuid]);
        @unlink($this->path($uuid));
        $this->audit->log('site.media_retired', $actor->id, 'site_media', $uuid, null, null, null, $request);
    }

    /** @param string $text texte d'une page ; renvoie les uuid d'images cités. @return list<string> */
    public static function referenced(string $text): array
    {
        preg_match_all('#/site/media/([0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12})#', $text, $m);
        return array_values(array_unique($m[1]));
    }
}
