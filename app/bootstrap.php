<?php
declare(strict_types=1);

use App\Core\Env;

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
Env::load(getenv('APP_ENV_FILE') ?: $root . '/.env');
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

$production = Env::get('APP_ENV', 'production') === 'production';
ini_set('display_errors', $production ? '0' : (Env::bool('APP_DEBUG') ? '1' : '0'));
ini_set('log_errors', '1');
ini_set('error_log', $root . '/storage/logs/php-error.log');
error_reporting(E_ALL);

return $root;
