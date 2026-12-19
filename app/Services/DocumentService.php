<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Request;
use App\Core\Uuid;
use App\Exceptions\HttpException;
use App\Exceptions\ValidationException;
use App\Repositories\ChildRepository;

/**
 * Documents administratifs privés : stockés hors DocumentRoot, nom aléatoire, chiffrés au repos (libsodium),
 * type vérifié côté serveur, intégrité contrôlée (SHA-256) à la lecture, accès journalisé.
 */
final class DocumentService
{
    public const CATEGORIES = [
        'ACTE_NAISSANCE' => 'Acte de naissance', 'CERTIFICAT' => 'Certificat', 'ASSURANCE' => 'Assurance',
        'PHOTO' => 'Photographie', 'AUTRE' => 'Autre document',
    ];
    private const TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    public function __construct(
        private readonly Database $db,
        private readonly ChildRepository $children,
        private readonly Crypto $crypto,
        private readonly AuditLogger $audit,
        private readonly UploadVerifier $uploads,
        private readonly string $baseDir,
        private readonly int $maxBytes = 5_242_880,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function listForChild(int $childId): array
    {
        return $this->db->all(
            "SELECT d.uuid, d.category, d.title, d.original_name, d.mime, d.size_bytes, d.valid_until, d.created_at, u.display_name AS uploader
             FROM documents d LEFT JOIN users u ON u.id = d.uploaded_by
             WHERE d.owner_type = 'child' AND d.owner_id = ? AND d.deleted_at IS NULL ORDER BY d.id DESC",
            [$childId]
        );
    }

    /**
     * @param array{name?:string,tmp_name?:string,size?:int,error?:int}|null $file
     * @param array<string,mixed> $in category, title, valid_until
     */
    public function store(Actor $actor, string $childUuid, ?array $file, array $in, Request $request): string
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $errors = [];
        $category = (string) ($in['category'] ?? '');
        if (!isset(self::CATEGORIES[$category])) {
            $errors['category'] = 'Catégorie invalide.';
        }
        $title = trim((string) ($in['title'] ?? ''));
        if ($title === '' || mb_strlen($title) > 190) {
            $errors['title'] = 'Titre obligatoire (190 caractères maximum).';
        }
        $valid = trim((string) ($in['valid_until'] ?? ''));
        if ($valid !== '' && \DateTimeImmutable::createFromFormat('!Y-m-d', $valid) === false) {
            $errors['valid_until'] = 'Date de validité invalide.';
        }
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !isset($file['tmp_name'])) {
            $errors['file'] = 'Aucun fichier reçu ou téléversement interrompu.';
        } elseif (!$this->uploads->isUploaded((string) $file['tmp_name'])) {
            throw new HttpException(400, 'Fichier non issu d\'un téléversement valide.');
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $tmp = (string) $file['tmp_name'];
        $size = (int) filesize($tmp);
        if ($size <= 0 || $size > $this->maxBytes) {
            throw new ValidationException(['file' => 'Fichier vide ou trop volumineux (maximum ' . intdiv($this->maxBytes, 1048576) . ' Mo).']);
        }
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new ValidationException(['file' => 'Format non accepté (PDF, JPG ou PNG uniquement).']);
        }
        $bytes = (string) file_get_contents($tmp);
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($mime !== self::TYPES[$ext]) {
            throw new ValidationException(['file' => 'Le contenu du fichier ne correspond pas à son extension.']);
        }
        if ($mime === 'application/pdf' && !str_starts_with($bytes, '%PDF-')) {
            throw new ValidationException(['file' => 'PDF invalide.']);
        }
        if (str_starts_with($mime, 'image/') && @getimagesizefromstring($bytes) === false) {
            throw new ValidationException(['file' => 'Image invalide ou corrompue.']);
        }
        if ($category === 'PHOTO' && !str_starts_with($mime, 'image/')) {
            throw new ValidationException(['file' => 'La photographie doit être une image JPG ou PNG.']);
        }

        $uuid = Uuid::v4();
        $rel = gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.enc';
        $abs = rtrim($this->baseDir, '/') . '/' . $rel;
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0700, true) && !is_dir(dirname($abs))) {
            throw new \RuntimeException('Stockage des documents indisponible.');
        }
        file_put_contents($abs, $this->crypto->encrypt($bytes, 'document'), LOCK_EX);
        chmod($abs, 0600);

        try {
            $this->db->transaction(function () use ($actor, $child, $uuid, $rel, $category, $title, $valid, $file, $bytes, $mime, $size, $request): void {
                $id = $this->db->insert('documents', [
                    'uuid' => $uuid, 'owner_type' => 'child', 'owner_id' => $child['id'], 'category' => $category, 'title' => $title,
                    'original_name' => mb_substr(preg_replace('/[^\p{L}\p{N}._ -]/u', '_', basename((string) $file['name'])) ?? 'document', 0, 190),
                    'storage_path' => $rel, 'sha256' => hash('sha256', $bytes), 'mime' => $mime, 'size_bytes' => $size, 'is_encrypted' => 1,
                    'visibility' => 'INSTITUTION', 'valid_until' => $valid === '' ? null : $valid, 'uploaded_by' => $actor->id, 'created_at' => gmdate('Y-m-d H:i:s'),
                ]);
                if ($category === 'PHOTO') {
                    $this->db->update('children', ['photo_document_id' => $id], ['id' => $child['id']]);
                }
                $this->audit->log('document.uploaded', $actor->id, 'document', $uuid, null, ['child' => $child['uuid'], 'category' => $category, 'size' => $size, 'mime' => $mime], (int) $child['current_antenne_id'], $request);
            });
        } catch (\Throwable $e) {
            @unlink($abs); // pas de fichier orphelin si la base échoue
            throw $e;
        }
        return $uuid;
    }

    /** @return array{meta:array<string,mixed>,bytes:string} */
    public function read(Actor $actor, string $childUuid, string $docUuid, Request $request): array
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $doc = $this->db->one("SELECT * FROM documents WHERE uuid = ? AND owner_type = 'child' AND owner_id = ? AND deleted_at IS NULL", [$docUuid, $child['id']]) ?? throw HttpException::notFound();
        return $this->readRow($doc, (int) $child['id'], $actor->id, $request);
    }

    /**
     * Lecture d'un document déjà autorisé par l'appelant (portail : le droit est vérifié par PortalAccess, jamais par ce service).
     * @param array<string,mixed> $doc @return array{meta:array<string,mixed>,bytes:string}
     */
    public function readRow(array $doc, int $childId, int $userId, Request $request): array
    {
        $bytes = $this->crypto->decrypt((string) file_get_contents($this->path($doc)), 'document');
        if (!hash_equals((string) $doc['sha256'], hash('sha256', $bytes))) {
            throw new \RuntimeException('Intégrité du document compromise.');
        }
        $this->db->insert('access_logs', ['user_id' => $userId, 'child_id' => $childId, 'resource' => 'document.' . $doc['category'], 'purpose' => $doc['uuid'], 'ip' => $request->ip(), 'created_at' => gmdate('Y-m-d H:i:s')]);
        return ['meta' => $doc, 'bytes' => $bytes];
    }

    public function delete(Actor $actor, string $childUuid, string $docUuid, Request $request): void
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        $doc = $this->db->one("SELECT * FROM documents WHERE uuid = ? AND owner_type = 'child' AND owner_id = ? AND deleted_at IS NULL", [$docUuid, $child['id']]) ?? throw HttpException::notFound();
        $this->db->transaction(function () use ($actor, $child, $doc, $request): void {
            $this->db->update('documents', ['deleted_at' => gmdate('Y-m-d H:i:s'), 'deleted_by' => $actor->id], ['id' => $doc['id']]);
            if ((int) $child['photo_document_id'] === (int) $doc['id']) {
                $this->db->update('children', ['photo_document_id' => null], ['id' => $child['id']]);
            }
            // Suppression logique : le fichier chiffré est conservé jusqu'à la procédure de rétention.
            $this->audit->log('document.deleted', $actor->id, 'document', $doc['uuid'], ['title' => $doc['title']], null, (int) $child['current_antenne_id'], $request);
        });
    }

    /** @return array{meta:array<string,mixed>,bytes:string}|null */
    public function photo(Actor $actor, string $childUuid, Request $request): ?array
    {
        $child = $this->children->findByUuidInScope($childUuid, $actor->scope) ?? throw HttpException::notFound();
        if ($child['photo_document_id'] === null) {
            return null;
        }
        $doc = $this->db->one('SELECT uuid FROM documents WHERE id = ? AND deleted_at IS NULL', [$child['photo_document_id']]);
        return $doc === null ? null : $this->read($actor, $childUuid, $doc['uuid'], $request);
    }

    /** @param array<string,mixed> $doc */
    private function path(array $doc): string
    {
        $p = rtrim($this->baseDir, '/') . '/' . $doc['storage_path'];
        // Défense en profondeur : le chemin stocké doit rester dans le répertoire de base.
        $real = realpath($p);
        $base = realpath($this->baseDir);
        if ($real === false || $base === false || !str_starts_with($real, $base . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Document introuvable.');
        }
        return $real;
    }
}
