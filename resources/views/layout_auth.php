<?php /** @var App\Core\View $v */ ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14602b">
<link rel="icon" href="/assets/img/icon-192.png" type="image/png">
<title><?= e($title ?? 'Connexion') ?> — CESPSY</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="<?= e(asset('/assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="auth-wrap">
  <section class="auth-hero d-none d-lg-flex">
    <div class="logo-chip mb-4 align-self-start"><img src="/assets/img/logo.jpg" alt="CESPSY — Cellule d'Éducation et de Suivi Psychologique" width="120" height="119"></div>
    <h2 class="display-6 fw-bold mb-3">Plateforme de gestion<br>et de <span>suivi intégré</span></h2>
    <p class="lead mb-4">Un espace sécurisé et collaboratif pour le suivi des enfants, la coordination des interventions et la communication avec les familles.</p>
    <div class="row g-3">
      <div class="col-6"><div class="feat"><?= icon('clipboard', 22) ?>Suivi des enfants</div></div>
      <div class="col-6"><div class="feat"><?= icon('users', 22) ?>Travail collaboratif</div></div>
      <div class="col-6"><div class="feat"><?= icon('chart', 22) ?>Rapports et statistiques</div></div>
      <div class="col-6"><div class="feat"><?= icon('lock', 22) ?>Communication sécurisée</div></div>
    </div>
  </section>
  <main class="auth-side">
    <div class="auth-card">
      <div class="text-center mb-4 d-lg-none"><img src="/assets/img/logo.jpg" alt="CESPSY" width="96" height="95"></div>
      <?php foreach ($v->flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <div class="card shadow-sm"><div class="card-body p-4">
        <div class="text-center text-success mb-2"><?= icon('lock', 28) ?></div>
        <h1 class="h4 text-center mb-3"><?= e($title ?? '') ?></h1>
        <?= $content ?>
      </div></div>
      <p class="text-center small text-muted mt-3 mb-0">Personnel et parents : une seule porte d'entrée, avec votre adresse e-mail.</p>
    </div>
  </main>
</div>
<script src="<?= e(asset('/assets/js/app.js')) ?>"></script>
</body>
</html>
