<?php
declare(strict_types=1);

use App\Core\Crypto;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;

require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/database/seeds/BaseSeeder.php';

date_default_timezone_set('UTC');
Env::set('APP_ENV', 'testing');
Env::set('APP_KEY', Crypto::generateKey());

/** Réinitialise le schéma de test une seule fois par exécution (base dédiée, données fictives). */
function tests_reset_schema(string $dbName): Database
{
    $db = Database::connect((string) Env::get('DB_HOST', '127.0.0.1'), 3306, $dbName, (string) Env::get('DB_USER'), (string) Env::get('DB_PASS'));
    $db->execute('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($db->all('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()') as $r) {
        $db->execute('DROP TABLE IF EXISTS `' . $r['t'] . '`');
    }
    $db->execute('SET FOREIGN_KEY_CHECKS = 1');
    return $db;
}

$db = tests_reset_schema((string) Env::get('DB_NAME'));
(new Migrator($db, dirname(__DIR__) . '/database/migrations'))->migrate();
(new BaseSeeder($db))->run();
