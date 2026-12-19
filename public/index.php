<?php
declare(strict_types=1);

// Point d'entrée unique. Le code applicatif vit hors DocumentRoot (voir docs/deployment-guide.md).
$root = require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\App;
use App\Core\Env;
use App\Core\Request;
use App\Core\Session;

$request = Request::fromGlobals();
$app = new App($root);
$app->c->get(Session::class)->startNative($root . '/storage/sessions', $request->isSecure() || Env::get('APP_ENV') === 'production');
$app->handle($request)->send();
