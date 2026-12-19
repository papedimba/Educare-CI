<?php
declare(strict_types=1);

namespace App\Services;

/** Vérifie qu'un fichier provient bien d'un téléversement HTTP (point d'injection pour les tests). */
class UploadVerifier
{
    public function isUploaded(string $path): bool
    {
        return is_uploaded_file($path);
    }
}
