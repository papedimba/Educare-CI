<?php
declare(strict_types=1);

namespace App\Services\Ops;

use App\Core\Database;
use PDO;
use PharData;
use RuntimeException;

/**
 * Sauvegarde chiffrée : base de données (dump SQL écrit en PHP, sans mysqldump ni shell) + documents.
 * Le fichier .ecbk est chiffré par flux (XChaCha20-Poly1305) avec une clé aléatoire, elle-même scellée
 * avec la CLÉ PUBLIQUE de sauvegarde. La clé privée n'est jamais sur le serveur : seule la direction
 * (ou son délégué) peut déchiffrer. Une sauvegarde volée sur l'hébergement est donc inexploitable.
 */
final class BackupService
{
    private const MAGIC = 'ECBK1';
    private const CHUNK = 65536;
    private const SEP = "\n-- @@\n";

    public function __construct(private readonly Database $db, private readonly string $backupDir, private readonly string $documentsDir, private readonly string $publicKeyFile)
    {
    }

    /** @return array{public:string,secret:string} clés en base64 */
    public static function generateKeypair(): array
    {
        $kp = sodium_crypto_box_keypair();
        return ['public' => base64_encode(sodium_crypto_box_publickey($kp)), 'secret' => base64_encode(sodium_crypto_box_secretkey($kp))];
    }

    /** @return string chemin du fichier .ecbk créé */
    public function create(?string $now = null): string
    {
        $pub = $this->publicKey();
        if (!is_dir($this->backupDir) && !mkdir($this->backupDir, 0750, true) && !is_dir($this->backupDir)) {
            throw new RuntimeException('Dossier de sauvegarde inaccessible.');
        }
        $stamp = $now ?? gmdate('Ymd-His');
        $work = $this->backupDir . '/.work-' . bin2hex(random_bytes(4));
        mkdir($work, 0700);
        try {
            $sql = $work . '/dump.sql';
            $tables = $this->dumpSql($sql);
            $docs = $work . '/documents.tar';
            $files = $this->archiveDocuments($docs);
            $manifest = [
                'format' => 1, 'created_at' => gmdate('Y-m-d\TH:i:s\Z'), 'tables' => $tables, 'document_files' => $files,
                'migrations' => (int) $this->db->value('SELECT COUNT(*) FROM schema_migrations'),
                'sha256' => ['dump.sql' => hash_file('sha256', $sql), 'documents.tar' => hash_file('sha256', $docs)],
            ];
            file_put_contents($work . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            $tar = $work . '/bundle.tar';
            $ph = new PharData($tar);
            foreach (['manifest.json', 'dump.sql', 'documents.tar'] as $f) {
                $ph->addFile($work . '/' . $f, $f);
            }
            unset($ph);
            $out = $this->backupDir . '/educare-' . $stamp . '.ecbk';
            $this->encryptFile($tar, $out . '.part', $pub);
            rename($out . '.part', $out);
            chmod($out, 0600);
            return $out;
        } finally {
            $this->rmTree($work);
        }
    }

    /**
     * Déchiffre, contrôle les empreintes et retourne le manifeste. Si $extractTo est fourni, y dépose dump.sql et documents.tar.
     * @return array<string,mixed>
     */
    public function verify(string $file, string $secretKeyB64, ?string $extractTo = null): array
    {
        $work = $this->backupDir . '/.verify-' . bin2hex(random_bytes(4));
        mkdir($work, 0700, true);
        try {
            $tar = $work . '/bundle.tar';
            $this->decryptFile($file, $tar, $secretKeyB64);
            $ph = new PharData($tar);
            $ph->extractTo($work . '/x');
            $manifest = json_decode((string) file_get_contents($work . '/x/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            foreach ($manifest['sha256'] as $name => $hash) {
                if (!hash_equals($hash, (string) hash_file('sha256', $work . '/x/' . $name))) {
                    throw new RuntimeException("Empreinte invalide pour $name : sauvegarde corrompue.");
                }
            }
            if ($extractTo !== null) {
                if (!is_dir($extractTo)) {
                    mkdir($extractTo, 0700, true);
                }
                copy($work . '/x/dump.sql', $extractTo . '/dump.sql');
                copy($work . '/x/documents.tar', $extractTo . '/documents.tar');
            }
            return $manifest;
        } finally {
            $this->rmTree($work);
        }
    }

    /**
     * Restaure dans une base VIDE (jamais la base courante) et un dossier de documents.
     * @return array<string,mixed> manifeste
     */
    public function restore(string $file, string $secretKeyB64, PDO $target, string $documentsTarget): array
    {
        if ((int) $target->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() > 0) {
            throw new RuntimeException('La base cible n\'est pas vide : restauration refusée.');
        }
        $work = $this->backupDir . '/.restore-' . bin2hex(random_bytes(4));
        try {
            $manifest = $this->verify($file, $secretKeyB64, $work);
            $this->importSql($target, $work . '/dump.sql');
            if (!is_dir($documentsTarget)) {
                mkdir($documentsTarget, 0750, true);
            }
            (new PharData($work . '/documents.tar'))->extractTo($documentsTarget, null, true);
            return $manifest;
        } finally {
            $this->rmTree($work);
        }
    }

    /**
     * Rotation : 7 sauvegardes quotidiennes, 4 hebdomadaires (dimanche), 12 mensuelles (le 1er) — à valider.
     * @return list<string> fichiers supprimés
     */
    public function rotate(): array
    {
        $files = glob($this->backupDir . '/educare-*.ecbk') ?: [];
        rsort($files);
        $keep = [];
        $weekly = $monthly = 0;
        foreach ($files as $i => $f) {
            if (!preg_match('/educare-(\d{8})-/', $f, $m)) {
                continue;
            }
            $d = \DateTimeImmutable::createFromFormat('Ymd', $m[1]);
            if ($i < 7) {
                $keep[$f] = true;
            }
            if ($d !== false && $d->format('w') === '0' && $weekly < 4 && !isset($keep[$f])) {
                $keep[$f] = true;
                $weekly++;
            }
            if ($d !== false && $d->format('j') === '1' && $monthly < 12) {
                $keep[$f] = true;
                $monthly++;
            }
        }
        $deleted = [];
        foreach ($files as $f) {
            if (!isset($keep[$f]) && unlink($f)) {
                $deleted[] = $f;
            }
        }
        return $deleted;
    }

    public function lastBackup(): ?array
    {
        $files = glob($this->backupDir . '/educare-*.ecbk') ?: [];
        if ($files === []) {
            return null;
        }
        rsort($files);
        return ['file' => $files[0], 'mtime' => (int) filemtime($files[0]), 'size' => (int) filesize($files[0])];
    }

    // ---------- dump / import ----------

    /** @return int nombre de tables */
    private function dumpSql(string $path): int
    {
        $pdo = $this->db->pdo();
        $h = fopen($path, 'wb');
        fwrite($h, "SET NAMES utf8mb4" . self::SEP . "SET FOREIGN_KEY_CHECKS=0" . self::SEP . "SET UNIQUE_CHECKS=0" . self::SEP . "SET time_zone='+00:00'" . self::SEP . "SET sql_mode='NO_AUTO_VALUE_ON_ZERO'" . self::SEP);
        $tables = $pdo->query("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($tables as $t) {
            $create = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', (string) $t) . '`')->fetch(PDO::FETCH_NUM);
            fwrite($h, 'DROP TABLE IF EXISTS `' . $t . '`' . self::SEP . $create[1] . self::SEP);
            $q = $pdo->query('SELECT * FROM `' . $t . '`', PDO::FETCH_NUM);
            $batch = [];
            $cols = null;
            while (($row = $q->fetch(PDO::FETCH_NUM)) !== false) {
                if ($cols === null) {
                    $cols = [];
                    for ($i = 0; $i < $q->columnCount(); $i++) {
                        $cols[] = '`' . $q->getColumnMeta($i)['name'] . '`';
                    }
                }
                $batch[] = '(' . implode(',', array_map([$this, 'lit'], $row)) . ')';
                if (count($batch) >= 200) {
                    fwrite($h, 'INSERT INTO `' . $t . '` (' . implode(',', $cols) . ') VALUES ' . implode(',', $batch) . self::SEP);
                    $batch = [];
                }
            }
            if ($batch !== []) {
                fwrite($h, 'INSERT INTO `' . $t . '` (' . implode(',', $cols) . ') VALUES ' . implode(',', $batch) . self::SEP);
            }
        }
        // déclencheurs (immuabilité comptable) : recréés APRÈS les données
        foreach ($pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC) as $tr) {
            $c = $pdo->query('SHOW CREATE TRIGGER `' . str_replace('`', '', (string) $tr['Trigger']) . '`')->fetch(PDO::FETCH_ASSOC);
            fwrite($h, preg_replace('/^CREATE DEFINER=`[^`]*`@`[^`]*` /', 'CREATE ', (string) $c['SQL Original Statement']) . self::SEP);
        }
        fwrite($h, "SET FOREIGN_KEY_CHECKS=1" . self::SEP);
        fclose($h);
        return count($tables);
    }

    private function lit(mixed $v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            return rtrim(rtrim(sprintf('%.17F', $v), '0'), '.');
        }
        $s = (string) $v;
        if ($s !== '' && (!mb_check_encoding($s, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $s))) {
            return '0x' . bin2hex($s);
        }
        return "'" . strtr($s, ['\\' => '\\\\', "'" => "\\'", "\n" => '\\n', "\r" => '\\r']) . "'";
    }

    private function importSql(PDO $target, string $file): void
    {
        $h = fopen($file, 'rb');
        $buf = '';
        while (!feof($h)) {
            $buf .= (string) fread($h, 1 << 20);
            while (($p = strpos($buf, self::SEP)) !== false) {
                $stmt = substr($buf, 0, $p);
                $buf = substr($buf, $p + strlen(self::SEP));
                if (trim($stmt) !== '') {
                    $target->exec($stmt);
                }
            }
        }
        fclose($h);
        if (trim($buf) !== '') {
            $target->exec($buf);
        }
    }

    private function archiveDocuments(string $tarPath): int
    {
        $ph = new PharData($tarPath);
        $n = 0;
        $dir = rtrim($this->documentsDir, '/');
        if (is_dir($dir)) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $ph->addFile($f->getPathname(), ltrim(substr($f->getPathname(), strlen($dir)), '/'));
                    $n++;
                }
            }
        }
        if ($n === 0) {
            $ph->addFromString('.empty', '');
        }
        return $n;
    }

    // ---------- chiffrement par flux ----------

    private function publicKey(): string
    {
        $k = is_file($this->publicKeyFile) ? base64_decode(trim((string) file_get_contents($this->publicKeyFile)), true) : false;
        if ($k === false || strlen($k) !== SODIUM_CRYPTO_BOX_PUBLICKEYBYTES) {
            throw new RuntimeException('Clé publique de sauvegarde absente : exécutez backup:keygen.');
        }
        return $k;
    }

    private function encryptFile(string $in, string $out, string $publicKey): void
    {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        $sealed = sodium_crypto_box_seal($key, $publicKey);
        $o = fopen($out, 'wb');
        fwrite($o, self::MAGIC . pack('n', strlen($sealed)) . $sealed . $header);
        $i = fopen($in, 'rb');
        while (!feof($i)) {
            $data = (string) fread($i, self::CHUNK);
            $last = feof($i);
            $c = sodium_crypto_secretstream_xchacha20poly1305_push($state, $data, '', $last ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            fwrite($o, pack('N', strlen($c)) . $c);
        }
        fclose($i);
        fclose($o);
        sodium_memzero($key);
    }

    private function decryptFile(string $in, string $out, string $secretKeyB64): void
    {
        $sk = base64_decode(trim($secretKeyB64), true);
        if ($sk === false || strlen($sk) !== SODIUM_CRYPTO_BOX_SECRETKEYBYTES) {
            throw new RuntimeException('Clé privée invalide.');
        }
        $pk = sodium_crypto_box_publickey_from_secretkey($sk);
        $i = fopen($in, 'rb');
        if ($i === false || fread($i, 5) !== self::MAGIC) {
            throw new RuntimeException('Fichier de sauvegarde invalide.');
        }
        $len = unpack('n', (string) fread($i, 2))[1];
        $key = sodium_crypto_box_seal_open((string) fread($i, $len), sodium_crypto_box_keypair_from_secretkey_and_publickey($sk, $pk));
        if ($key === false) {
            throw new RuntimeException('Clé privée incorrecte pour cette sauvegarde.');
        }
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($i, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), $key);
        $o = fopen($out, 'wb');
        $final = false;
        while (!feof($i)) {
            $l = fread($i, 4);
            if ($l === false || $l === '') {
                break;
            }
            $n = unpack('N', $l)[1];
            $r = sodium_crypto_secretstream_xchacha20poly1305_pull($state, (string) fread($i, $n));
            if ($r === false) {
                throw new RuntimeException('Sauvegarde altérée ou tronquée.');
            }
            fwrite($o, $r[0]);
            $final = $r[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL;
        }
        fclose($i);
        fclose($o);
        if (!$final) {
            throw new RuntimeException('Sauvegarde tronquée (marqueur de fin absent).');
        }
    }

    private function rmTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
