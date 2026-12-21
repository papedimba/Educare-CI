<?php
// Faux serveur SMTP local pour les tests (jamais d'accès réseau externe). Usage : php fake_smtp.php <port> <fichier> [refuse-auth]
$port = (int) $argv[1];
$out = $argv[2];
$refuse = ($argv[3] ?? '') === 'refuse-auth';
$srv = stream_socket_server("tcp://127.0.0.1:$port", $e, $s);
fwrite(STDOUT, "ready\n");
$c = stream_socket_accept($srv, 10);
$log = '';
$say = static function (string $l) use ($c): void { fwrite($c, $l . "\r\n"); };
$say('220 fake ESMTP');
$data = false;
while (($line = fgets($c)) !== false) {
    $log .= $line;
    if ($data) {
        if (rtrim($line) === '.') { $data = false; $say('250 queued'); }
        continue;
    }
    $u = strtoupper(substr($line, 0, 4));
    if ($u === 'EHLO') { $say('250-fake'); $say('250 AUTH LOGIN'); }
    elseif ($u === 'AUTH') { $say('334 VXNlcm5hbWU6'); $log .= fgets($c); $say('334 UGFzc3dvcmQ6'); $log .= fgets($c); $say($refuse ? '535 refused' : '235 ok'); if ($refuse) { break; } }
    elseif ($u === 'MAIL' || $u === 'RCPT') { $say('250 ok'); }
    elseif ($u === 'DATA') { $data = true; $say('354 go'); }
    elseif ($u === 'QUIT') { $say('221 bye'); break; }
}
file_put_contents($out, $log);
