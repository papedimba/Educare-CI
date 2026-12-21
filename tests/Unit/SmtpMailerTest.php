<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\SmtpMailer;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/** Essais contre un faux serveur SMTP local (127.0.0.1) : aucun accès réseau externe, adresses fictives. */
final class SmtpMailerTest extends TestCase
{
    /** @return array{0:resource,1:int,2:string} */
    private function server(string $mode = ''): array
    {
        $s = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr((string) stream_socket_get_name($s, false), strrpos((string) stream_socket_get_name($s, false), ':') + 1);
        fclose($s);
        $out = sys_get_temp_dir() . '/smtp-' . bin2hex(random_bytes(4)) . '.log';
        $p = proc_open([PHP_BINARY, __DIR__ . '/../Support/fake_smtp.php', (string) $port, $out, $mode], [1 => ['pipe', 'w']], $pipes);
        fgets($pipes[1]); // « ready »
        return [$p, $port, $out];
    }

    public function testSendsEncodedMessageWithAuthentication(): void
    {
        [$p, $port, $out] = $this->server();
        (new SmtpMailer('127.0.0.1', $port, 'none', 'compte@exemple.test', 'secret-fictif', 'no-reply@exemple.test', 'CESPSY'))
            ->send('parent@exemple.test', 'Invitation à l\'Espace Parents', "Bonjour,\nLien : https://exemple.test/x\n.\nligne seule avec point");
        proc_close($p);
        $log = (string) file_get_contents($out);
        @unlink($out);
        $this->assertStringContainsString('RCPT TO:<parent@exemple.test>', $log);
        $this->assertStringContainsString(base64_encode('compte@exemple.test'), $log);
        $this->assertStringContainsString('Subject: =?UTF-8?B?' . base64_encode('Invitation à l\'Espace Parents') . '?=', $log);
        $this->assertStringNotContainsString('https://exemple.test/x', $log, 'corps encodé en base64');
        $this->assertStringContainsString(chunk_split(base64_encode("Bonjour,\nLien : https://exemple.test/x\n.\nligne seule avec point"), 76, "\r\n"), $log);
    }

    public function testRefusedAuthenticationThrows(): void
    {
        [$p, $port, $out] = $this->server('refuse-auth');
        $this->expectException(RuntimeException::class);
        try {
            (new SmtpMailer('127.0.0.1', $port, 'none', 'u@exemple.test', 'mauvais', 'no-reply@exemple.test', 'CESPSY'))->send('p@exemple.test', 'x', 'y');
        } finally {
            proc_close($p);
            @unlink($out);
        }
    }

    public function testRejectsHeaderInjectionPlainRemoteAndBadSettings(): void
    {
        $m = new SmtpMailer('127.0.0.1', 1, 'none', '', '', 'no-reply@exemple.test', 'CESPSY');
        foreach ([['p@exemple.test', "x\r\nBcc: a@b.test"], ["p@exemple.test\r\nBcc: a@b.test", 'x']] as [$to, $sub]) {
            try {
                $m->send($to, $sub, 'y');
                $this->fail('injection acceptée');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(RuntimeException::class);
        new SmtpMailer('smtp.exemple.test', 25, 'none', 'u', 'p', 'no-reply@exemple.test', 'CESPSY');
    }

    public function testInvalidFromAndEncryptionAreRefused(): void
    {
        foreach ([['ssl', 'pas-une-adresse'], ['starttls', 'no-reply@exemple.test']] as [$enc, $from]) {
            try {
                new SmtpMailer('smtp.exemple.test', 465, $enc, '', '', $from, 'CESPSY');
                $this->fail('réglage invalide accepté');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
