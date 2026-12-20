<?php /** @var App\Core\View $v */ ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14602b">
<link rel="icon" href="/assets/img/icon-192.png" type="image/png">
<title><?= e($title ?? 'EDUCARE CI') ?> — CESPSY</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css" rel="stylesheet">
</head>
<body class="app-staff">
<div class="app-shell">
  <aside class="sidebar offcanvas-lg offcanvas-start no-print" tabindex="-1" id="sidebar" aria-label="Menu principal">
    <div class="sidebar-head">
      <a href="/" class="sidebar-brand"><img src="/assets/img/logo.jpg" alt="" width="44" height="44" class="brand-logo"><span><strong>CESPSY</strong><small>Plateforme de suivi</small></span></a>
      <button type="button" class="btn-close btn-close-white d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Fermer le menu"></button>
    </div>
    <nav class="sidebar-body">
      <div class="side-group"><ul class="nav flex-column"><li class="nav-item"><a class="side-link<?= $v->currentPath === '/' ? ' active' : '' ?>" href="/"><?= icon('home', 18) ?><span>Tableau de bord</span></a></li></ul></div>
      <?php require __DIR__ . '/partials/staff_nav.php'; ?>
    </nav>
    <?php if ($v->user): ?>
    <div class="sidebar-foot">
      <div class="small text-white-50">Connecté</div>
      <div class="fw-semibold text-white text-truncate"><?= e($v->user['display_name']) ?></div>
      <div class="d-flex gap-2 mt-2">
        <a class="btn btn-sm btn-outline-light flex-fill" href="/password/change">Mot de passe</a>
        <form method="post" action="/logout" class="m-0 flex-fill"><?= $v->csrfField() ?><button class="btn btn-sm btn-light w-100" type="submit">Déconnexion</button></form>
      </div>
    </div>
    <?php endif; ?>
  </aside>

  <div class="app-main">
    <header class="topbar no-print">
      <button class="btn btn-icon d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Ouvrir le menu"><?= icon('menu', 24) ?></button>
      <div class="topbar-title"><?= e($title ?? '') ?></div>
      <?php if ($v->user): ?>
      <a class="btn btn-icon position-relative" href="/notifications" aria-label="Notifications<?= $v->unread > 0 ? ' (' . (int) $v->unread . ' non lues)' : '' ?>"><?= icon('bell', 22) ?><?php if ($v->unread > 0): ?><span class="badge-dot"><?= (int) $v->unread ?></span><?php endif; ?></a>
      <span class="topbar-user d-none d-md-inline"><?= e($v->user['display_name']) ?></span>
      <?php endif; ?>
    </header>
    <main class="app-content">
      <?php foreach ($v->flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <h1 class="h3 mb-4 page-title"><?= e($title ?? '') ?></h1>
      <?= $content ?>
    </main>
  </div>
</div>

<?php if ($v->user): ?>
<nav class="bottom-nav d-lg-none no-print" aria-label="Accès rapide">
  <a href="/" class="<?= $v->currentPath === '/' ? 'active' : '' ?>"><?= icon('home', 22) ?><span>Accueil</span></a>
  <?php if ($v->can('children.view')): ?><a href="/children" class="<?= trim($v->active('/children')) ?>"><?= icon('users', 22) ?><span>Enfants</span></a><?php endif; ?>
  <?php if ($v->can('appointments.view') || $v->can('appointments.manage')): ?><a href="/planning/appointments" class="<?= trim($v->active('/planning/appointments')) ?>"><?= icon('calendar', 22) ?><span>Agenda</span></a><?php endif; ?>
  <a href="/notifications" class="<?= trim($v->active('/notifications')) ?>"><?= icon('bell', 22) ?><span>Alertes<?= $v->unread > 0 ? ' (' . (int) $v->unread . ')' : '' ?></span></a>
  <button type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar"><?= icon('grid', 22) ?><span>Plus</span></button>
</nav>
<?php endif; ?>
<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script src="/assets/js/app.js"></script>
</body>
</html>
