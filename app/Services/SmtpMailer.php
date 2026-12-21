<?php
declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/**
 * Mailer SMTP minimal, sans dépendance : TLS implicite (port 465) ou STARTTLS (port 587), authentification
 * LOGIN, certificat du serveur vérifié. Le chiffrement ne peut être désactivé que vers une adresse locale (essais).
 * Aucun contenu de message n'est journalisé.
 */
final class SmtpMailer implements Mailer
{
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $encryption, // ssl | tls | none
        private readonly string $user,
        private readonly string $pass,
        private readonly string $from,
        private readonly string $fromName,
        private readonly int $timeout = 15,
    ) {
        if (!in_array($encryption, ['ssl', 'tls', 'none'], true)) {
            throw new RuntimeException('MAIL_ENCRYPTION doit valoir ssl, tls ou none.');
        }
        if ($encryption === 'none' && !in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            throw new RuntimeException("Envoi SMTP non chiffré refusé hors de la machine locale.");
        }
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException("MAIL_FROM n'est pas une adresse valide.");
        }
    }

    public function send(string $to, string $subject, string $body): void
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $subject . $this->fromName) === 1) {
            throw new RuntimeException('Adresse ou en-tête invalide.');
        }
        $target = ($this->encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $this->host]]);
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($target, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!is_resource($fp)) {
            throw new RuntimeException('Connexion SMTP impossible.');
        }
        stream_set_timeout($fp, $this->timeout);
        try {
            $this->expect($fp, [220]);
            $domain = parse_url((string) \App\Core\Env::get('APP_URL', 'http://localhost'), PHP_URL_HOST) ?: 'localhost';
            $this->cmd($fp, 'EHLO ' . $domain, [250]);
            if ($this->encryption === 'tls') {
                $this->cmd($fp, 'STARTTLS', [220]);
                if (@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new RuntimeException('Négociation TLS refusée.');
                }
                $this->cmd($fp, 'EHLO ' . $domain, [250]);
            }
            if ($this->user !== '') {
                $this->cmd($fp, 'AUTH LOGIN', [334]);
                $this->cmd($fp, base64_encode($this->user), [334]);
                $this->cmd($fp, base64_encode($this->pass), [235], true);
            }
            $this->cmd($fp, 'MAIL FROM:<' . $this->from . '>', [250]);
            $this->cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd($fp, 'DATA', [354]);
            fwrite($fp, $this->message($to, $subject, $body) . "\r\n.\r\n");
            $this->expect($fp, [250]);
            $this->cmd($fp, 'QUIT', [221, 250]);
        } finally {
            fclose($fp);
        }
    }

    private function message(string $to, string $subject, string $body): string
    {
        $from = $this->fromName !== '' ? '=?UTF-8?B?' . base64_encode($this->fromName) . '?= <' . $this->from . '>' : $this->from;
        $h = [
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            'From: ' . $from,
            'To: ' . $to,
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . (explode('@', $this->from)[1] ?? 'localhost') . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
            'Auto-Submitted: auto-generated',
        ];
        return implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    }

    /** @param resource $fp @param list<int> $ok */
    private function cmd($fp, string $line, array $ok, bool $secret = false): void
    {
        fwrite($fp, $line . "\r\n");
        $this->expect($fp, $ok);
    }

    /** @param resource $fp @param list<int> $ok */
    private function expect($fp, array $ok): void
    {
        $code = 0;
        do {
            $l = fgets($fp, 1024);
            if ($l === false) {
                throw new RuntimeException('Réponse SMTP absente.');
            }
            $code = (int) substr($l, 0, 3);
        } while (isset($l[3]) && $l[3] === '-');
        if (!in_array($code, $ok, true)) {
            throw new RuntimeException('Le serveur SMTP a refusé la commande (code ' . $code . ').');
        }
    }
}
