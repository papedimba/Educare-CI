<?php /** @var App\Core\View $v */ ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#1f5f8b">
<link rel="icon" href="/assets/img/icon.svg" type="image/svg+xml">
<title><?= e($title ?? 'Accueil') ?> — EDUCARE CI</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-md navbar-dark bg-ec">
  <div class="container">
    <a class="navbar-brand" href="/site">EDUCARE CI</a>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <?php foreach ($pages as $slug => $label): if ($slug !== 'accueil' && $slug !== 'contact' && in_array($slug, $liveSlugs, true)): ?><a class="btn btn-sm btn-outline-light" href="/site/pages/<?= e($slug) ?>"><?= e($label) ?></a><?php endif; endforeach; ?>
      <a class="btn btn-sm btn-outline-light" href="/site/actualites">Actualités</a>
      <?php if ($antennes !== []): ?><a class="btn btn-sm btn-outline-light" href="/site/antennes">Antennes</a><?php endif; ?>
      <a class="btn btn-sm btn-light" href="/site/formulaires/contact">Contact</a>
      <a class="btn btn-sm btn-warning" href="/login">Espace connecté</a>
    </div>
  </div>
</nav>
<main class="container py-4">
  <?php foreach ($v->flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?= $content ?>
</main>
<footer class="container py-4 small text-muted border-top">
  <div class="d-flex flex-wrap gap-3">
    <a href="/site/formulaires/preinscription">Demande de préinscription</a>
    <a href="/site/formulaires/rendez-vous">Demander un rendez-vous</a>
    <a href="/site/formulaires/contact">Nous contacter</a>
  </div>
  <p class="mt-2 mb-0">Les informations transmises par ces formulaires sont lues par le personnel habilité, ne servent qu'à vous recontacter et sont supprimées après la durée de conservation de l'établissement.</p>
</footer>
<script src="/assets/js/app.js"></script>
</body>
</html>
