<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Migrateur SQL versionné. Les fichiers appliqués sont immuables (checksum vérifié). */
final class Migrator
{
    public function __construct(private readonly Database $db, private readonly string $dir)
    {
    }

    /** @return list<string> versions appliquées pendant cet appel */
    public function migrate(): array
    {
        $this->db->execute('CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(190) NOT NULL PRIMARY KEY,
            checksum CHAR(64) NOT NULL,
            applied_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $applied = [];
        foreach ($this->db->all('SELECT version, checksum FROM schema_migrations') as $r) {
            $applied[$r['version']] = $r['checksum'];
        }

        $files = glob(rtrim($this->dir, '/') . '/*.sql') ?: [];
        sort($files);
        $done = [];
        foreach ($files as $file) {
            $version = basename($file, '.sql');
            $sql = (string) file_get_contents($file);
            $checksum = hash('sha256', $sql);
            if (isset($applied[$version])) {
                if (!hash_equals($applied[$version], $checksum)) {
                    throw new RuntimeException("Migration $version modifiée après application (checksum différent).");
                }
                continue;
            }
            // MySQL/MariaDB : le DDL provoque un commit implicite ; pas de transaction englobante.
            foreach ($this->split($sql) as $statement) {
                $this->db->pdo()->exec($statement);
            }
            $this->db->insert('schema_migrations', ['version' => $version, 'checksum' => $checksum, 'applied_at' => gmdate('Y-m-d H:i:s')]);
            $done[] = $version;
        }
        return $done;
    }

    /** @return list<string> */
    private function split(string $sql): array
    {
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        return array_values(array_filter(array_map('trim', explode(";\n", $sql . "\n")), static fn ($s) => $s !== ''));
    }
}
