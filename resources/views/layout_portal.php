<?php /** @var App\Core\View $v */ ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14602b">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/assets/img/icon-192.png" type="image/png">
<title><?= e($title ?? 'Espace parent') ?> — CESPSY</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css" rel="stylesheet">
</head>
<body class="app-parent">
<header class="parent-top no-print">
  <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
    <a class="brand" href="/portal"><img src="/assets/img/logo.jpg" alt="" width="42" height="42" class="brand-logo"><span>CESPSY<small>Espace Parents</small></span></a>
    <div class="d-flex align-items-center gap-2 flex-wrap">
      <a class="btn btn-sm btn-outline-light position-relative" href="/notifications"><?= icon('bell', 16) ?> Notifications<?= $v->unread > 0 ? ' <span class="badge text-bg-warning">' . (int) $v->unread . '</span>' : '' ?></a>
      <a class="btn btn-sm btn-outline-light" href="/portal/whatsapp">WhatsApp</a>
      <a class="btn btn-sm btn-outline-light" href="/password/change">Mot de passe</a>
      <form method="post" action="/logout" class="m-0"><?= $v->csrfField() ?><button class="btn btn-sm btn-light" type="submit">Déconnexion</button></form>
    </div>
  </div>
</header>
<main class="container py-4">
  <?php foreach ($v->flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?php if (isset($link)): ?>
    <nav aria-label="Navigation de l'enfant" class="mb-3 no-print">
      <a href="/portal" class="small">← Mes enfants</a>
      <?php $base = '/portal/children/' . $link['uuid']; $p = $link['perms']; ?>
      <div class="child-tabs mt-2">
        <a class="btn btn-sm btn-outline-primary" href="<?= e($base) ?>"><?= e($link['first_name']) ?></a>
        <?php if ($p['portal.attendance.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/attendance">Présences</a><?php endif; ?>
        <?php if ($p['portal.appointments.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/appointments">Rendez-vous</a><?php endif; ?>
        <?php if ($p['portal.boarding.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/boarding">Internat</a><?php endif; ?>
        <?php if ($p['portal.coaching.view'] || $p['portal.coaching.register']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/coaching">Coaching parental</a><?php endif; ?>
        <?php if ($p['portal.intervention.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/interventions">Interventions scolaires</a><?php endif; ?>
        <?php if ($p['portal.leisure.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/leisure">Loisirs</a><?php endif; ?>
        <?php if ($p['portal.support.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/support">Soutien scolaire</a><?php endif; ?>
        <?php if ($p['portal.followups.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/followups">Suivis</a><?php endif; ?>
        <?php if ($p['portal.documents.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/reportcards">Bulletins</a><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/documents">Documents</a><?php endif; ?>
        <?php if ($p['portal.invoices.view']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/invoices">Factures</a><?php endif; ?>
        <?php if ($p['portal.messages.use']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/messages">Messages</a><?php endif; ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/requests">Demandes</a>
      </div>
    </nav>
  <?php endif; ?>
  <h1 class="h4 mb-3"><?= e($title ?? '') ?></h1>
  <?= $content ?>
</main>
<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script src="/assets/js/app.js"></script>
<script src="/assets/js/pwa.js"></script>
</body>
</html>
