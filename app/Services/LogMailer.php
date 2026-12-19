<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Mailer de DÉVELOPPEMENT : écrit le message dans un fichier local. Le contenu peut contenir un lien secret :
 * refusé en production. Un mailer SMTP (PHPMailer) sera ajouté avant la mise en production.
 */
final class LogMailer implements Mailer
{
    public function __construct(private readonly string $file, private readonly bool $production)
    {
    }

    public function send(string $to, string $subject, string $body): void
    {
        if ($this->production) {
            throw new RuntimeException("Aucun mailer SMTP configuré : l'envoi d'e-mails est indisponible en production.");
        }
        file_put_contents($this->file, "--- " . gmdate('c') . " À: $to | $subject\n$body\n", FILE_APPEND | LOCK_EX);
    }
}
