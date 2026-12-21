<?php
declare(strict_types=1);

// Point d'entrée unique. Le code applicatif vit hors DocumentRoot (voir docs/deployment-guide.md).
$root = require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\App;
use App\Core\Env;
use App\Core\Request;
use App\Core\Session;

// Mode maintenance (php bin/console maintenance:on) : réponse 503 avant tout traitement.
if (is_file($root . '/storage/maintenance.flag')) {
    http_response_code(503);
    header('Retry-After: 600');
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="robots" content="noindex"><title>Maintenance — EDUCARE CI</title><body style="font-family:sans-serif;max-width:32rem;margin:4rem auto;padding:0 1rem"><h1>Maintenance en cours</h1><p>Le service est momentanément indisponible. Merci de réessayer dans quelques minutes.</p></body></html>';
    exit;
}

$request = Request::fromGlobals();

// Un domaine pour le site public, un autre pour l'application (PUBLIC_HOST / APP_HOST dans .env ; voir App\Core\HostPolicy).
$hostRule = \App\Core\HostPolicy::decide((string) ($request->server['HTTP_HOST'] ?? ''), $request->path, (string) Env::get('PUBLIC_HOST', ''), (string) Env::get('APP_HOST', ''));
if ($hostRule['action'] === 'redirect') {
    $qs = (string) ($request->server['QUERY_STRING'] ?? '');
    header('Location: ' . ($request->isSecure() ? 'https' : 'http') . '://' . $hostRule['host'] . $request->path . ($qs !== '' ? '?' . $qs : ''), true, 302);
    exit;
}
if ($hostRule['action'] === 'rewrite') {
    $request = $request->withPath($hostRule['path']);
}
$app = new App($root);
$app->c->get(Session::class)->startNative($root . '/storage/sessions', $request->isSecure() || Env::get('APP_ENV') === 'production');
$app->handle($request)->send();
