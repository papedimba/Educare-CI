<?php
declare(strict_types=1);

/**
 * Pré-vérification d'un hébergement avant installation d'EDUCARE CI (question B2).
 * Fichier autonome : aucune dépendance, aucune installation requise. À lancer UNE fois, en ligne de commande, hors DocumentRoot :
 *
 *   php hosting-preflight.php                       # contrôles PHP et système
 *   PF_DB_HOST=… PF_DB_NAME=… PF_DB_USER=… PF_DB_PASS=… php hosting-preflight.php   # + contrôles MySQL/MariaDB (base VIDE de test)
 *   PF_SMTP=hote:port  PF_HTTPS=hote  php hosting-preflight.php                    # + connexions sortantes facultatives
 *
 * Ne lit ni n'écrit aucune donnée d'enfant. Avec une base, crée puis supprime des tables « pf_* » de test : n'utiliser qu'une base vide
 * ou dédiée au test. Les mots de passe ne sont jamais affichés. Renvoyer uniquement le compte rendu affiché (sans le fichier .env).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$ko = 0;
$warn = 0;
$line = static function (string $status, string $label, string $detail = '') use (&$ko, &$warn): void {
    if ($status === 'KO') {
        $ko++;
    } elseif ($status === 'AVERT') {
        $warn++;
    }
    printf("[%-5s] %s%s\n", $status, $label, $detail !== '' ? " — $detail" : '');
};
$check = static fn (bool $ok, string $label, string $detail = '', bool $critical = true) => $line($ok ? 'OK' : ($critical ? 'KO' : 'AVERT'), $label, $detail);

echo "EDUCARE CI — pré-vérification de l'hébergement\n";
echo 'Date (UTC) : ' . gmdate('Y-m-d H:i') . "\n\n== PHP ==\n";
$check(PHP_VERSION_ID >= 80200, 'PHP >= 8.2 (cible 8.4)', PHP_VERSION);
$check(PHP_VERSION_ID >= 80400, 'PHP 8.4 (cible)', PHP_VERSION, false);
foreach (['pdo_mysql' => true, 'mbstring' => true, 'sodium' => true, 'openssl' => true, 'json' => true, 'fileinfo' => true, 'intl' => false, 'curl' => false, 'gd' => false, 'zip' => false, 'phar' => false] as $ext => $crit) {
    $check(extension_loaded($ext), "extension $ext", $crit ? 'requise' : 'recommandée', $crit);
}
if (extension_loaded('sodium')) {
    $key = sodium_crypto_secretbox_keygen();
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $ok = sodium_crypto_secretbox_open(sodium_crypto_secretbox('essai', $n, $key), $n, $key) === 'essai';
    $check($ok, 'libsodium : chiffrement authentifié fonctionnel');
    $check(defined('SODIUM_CRYPTO_BOX_SEALBYTES'), 'libsodium : chiffrement à clé publique (sauvegardes)');
}
$check(defined('PASSWORD_ARGON2ID'), 'hachage Argon2id disponible', '', true);
if (defined('PASSWORD_ARGON2ID')) {
    $t = microtime(true);
    password_hash('essai-de-performance', PASSWORD_ARGON2ID);
    $ms = (int) ((microtime(true) - $t) * 1000);
    $check($ms < 1500, 'Argon2id : durée d\'un hachage', "$ms ms", false);
}
$mem = (string) ini_get('memory_limit');
$bytes = (int) $mem * (stripos($mem, 'g') !== false ? 1073741824 : (stripos($mem, 'm') !== false ? 1048576 : (stripos($mem, 'k') !== false ? 1024 : 1)));
$check($mem === '-1' || $bytes >= 128 * 1048576, 'memory_limit >= 128 Mo', $mem, false);
$check((int) ini_get('max_execution_time') === 0 || (int) ini_get('max_execution_time') >= 30, 'max_execution_time >= 30 s (cron : illimité en CLI)', (string) ini_get('max_execution_time'), false);
$check(ini_get('display_errors') === '' || in_array(strtolower((string) ini_get('display_errors')), ['0', 'off', 'stderr'], true) || PHP_SAPI === 'cli', 'display_errors désactivé en web', 'à vérifier dans cPanel (MultiPHP INI)', false);
$disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
$check(!in_array('proc_open', $disabled, true) && !in_array('exec', $disabled, true), 'exec/proc_open non bloquées (facultatif)', implode(',', array_filter($disabled)) ?: 'aucune fonction bloquée', false);
$check(function_exists('random_bytes'), 'random_bytes');
$check(in_array('Africa/Abidjan', DateTimeZone::listIdentifiers(), true), 'fuseau Africa/Abidjan connu');

echo "\n== Système ==\n";
$dir = __DIR__;
$check(is_writable($dir), 'dossier courant inscriptible (essai de stockage)', $dir);
$free = @disk_free_space($dir);
$check($free === false || $free > 5 * 1073741824, 'espace disque libre > 5 Go', $free === false ? 'indéterminé' : round($free / 1073741824, 1) . ' Go', false);
$test = $dir . '/.pf_' . bin2hex(random_bytes(4));
$check(@file_put_contents($test, 'x') === 1 && @unlink($test), 'écriture et suppression de fichier');
$check(PHP_OS_FAMILY === 'Linux', 'système Linux', PHP_OS, false);
echo 'Binaire PHP CLI : ' . PHP_BINARY . " (à utiliser dans les tâches cron)\n";
echo 'SAPI : ' . PHP_SAPI . ' ; utilisateur : ' . (function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user()) . "\n";

echo "\n== Base de données ==\n";
$host = getenv('PF_DB_HOST') ?: '';
if ($host === '') {
    $line('INFO', 'non testée', 'définir PF_DB_HOST, PF_DB_NAME, PF_DB_USER, PF_DB_PASS pour tester MySQL/MariaDB');
} else {
    try {
        $pdo = new PDO('mysql:host=' . $host . ';dbname=' . (getenv('PF_DB_NAME') ?: '') . ';charset=utf8mb4', (string) getenv('PF_DB_USER'), (string) getenv('PF_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $line('OK', 'connexion', $version);
        $maria = stripos($version, 'mariadb') !== false;
        preg_match('/(\d+)\.(\d+)\.(\d+)/', $version, $m);
        $vid = isset($m[1]) ? (int) $m[1] * 10000 + (int) $m[2] * 100 + (int) $m[3] : 0;
        $check($maria ? $vid >= 100200 : $vid >= 80016, 'contraintes CHECK appliquées (MariaDB >= 10.2 ou MySQL >= 8.0.16)', $version);
        $engines = $pdo->query("SELECT ENGINE FROM information_schema.engines WHERE ENGINE = 'InnoDB' AND SUPPORT IN ('YES','DEFAULT')")->fetchColumn();
        $check($engines === 'InnoDB', 'moteur InnoDB');
        $check((string) $pdo->query('SELECT @@character_set_database')->fetchColumn() !== '' , 'jeu de caractères de la base', (string) $pdo->query('SELECT @@character_set_database')->fetchColumn(), false);
        $pdo->exec('DROP TABLE IF EXISTS pf_t, pf_log');
        $pdo->exec('CREATE TABLE pf_t (id INT PRIMARY KEY AUTO_INCREMENT, v VARCHAR(10) NOT NULL, CONSTRAINT pf_ck CHECK (v <> \'x\')) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $pdo->exec('CREATE TABLE pf_log (id INT PRIMARY KEY AUTO_INCREMENT, n INT) ENGINE=InnoDB');
        $line('OK', 'droit CREATE TABLE');
        try {
            $pdo->exec('INSERT INTO pf_t (v) VALUES (\'x\')');
            $line('KO', 'contrainte CHECK ignorée (les règles SQL de sécurité ne seraient pas appliquées)');
        } catch (PDOException) {
            $line('OK', 'contrainte CHECK appliquée');
        }
        try {
            $pdo->exec("CREATE TRIGGER pf_trg BEFORE UPDATE ON pf_t FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'interdit'");
            $pdo->exec("INSERT INTO pf_t (v) VALUES ('a')");
            try {
                $pdo->exec("UPDATE pf_t SET v = 'b'");
                $line('KO', 'déclencheur non appliqué (immuabilité comptable impossible)');
            } catch (PDOException) {
                $line('OK', 'privilège TRIGGER et déclencheurs appliqués (immuabilité comptable)');
            }
            $pdo->exec('DROP TRIGGER pf_trg');
        } catch (PDOException $e) {
            $line('KO', 'privilège TRIGGER absent ou déclencheurs interdits', 'SQLSTATE ' . $e->getCode());
        }
        $pdo->exec('DROP TABLE IF EXISTS pf_t, pf_log');
        $line('OK', 'nettoyage des tables de test');
        $pdo->exec("CREATE TEMPORARY TABLE pf_tx (id INT) ENGINE=InnoDB");
        $line('OK', 'tables temporaires');
    } catch (Throwable $e) {
        $line('KO', 'connexion ou droits', get_class($e) . ' (vérifier PF_DB_*)');
    }
}

echo "\n== Connexions sortantes (facultatif) ==\n";
$smtp = getenv('PF_SMTP') ?: '';
if ($smtp !== '') {
    [$h, $p] = array_pad(explode(':', $smtp, 2), 2, '587');
    $fp = @fsockopen($h, (int) $p, $errno, $errstr, 5);
    $check($fp !== false, "SMTP $h:$p joignable", $fp === false ? "$errstr" : '', false);
    if ($fp) {
        fclose($fp);
    }
} else {
    $line('INFO', 'SMTP non testé', 'PF_SMTP=hote:port');
}
$https = getenv('PF_HTTPS') ?: '';
if ($https !== '') {
    $fp = @stream_socket_client('ssl://' . $https . ':443', $errno, $errstr, 5);
    $check($fp !== false, "HTTPS sortant vers $https", $fp === false ? $errstr : '', false);
    if ($fp) {
        fclose($fp);
    }
} else {
    $line('INFO', 'HTTPS sortant non testé', 'PF_HTTPS=graph.facebook.com (seulement si WhatsApp est activé)');
}

echo "\n== Résumé ==\n";
echo $ko === 0 ? ($warn > 0 ? "Compatible, avec $warn avertissement(s).\n" : "Compatible.\n") : "NON compatible : $ko point(s) bloquant(s) [KO] à régler avec l'hébergeur.\n";
echo "À faire manuellement dans cPanel (non détectable ici) : cron, SSH, certificat HTTPS, DocumentRoot limité à public/, sauvegardes de l'hébergeur et localisation des serveurs (écrit).\n";
exit($ko === 0 ? 0 : 1);
