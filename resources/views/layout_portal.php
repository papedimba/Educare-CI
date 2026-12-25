<?php /** @var App\Core\View $v */
$hero = $hero ?? false;
$kids = $v->portalChildren;
$cur = $link ?? ($kids[0] ?? null);
$base = $cur ? '/portal/children/' . $cur['uuid'] : null;
$perm = $cur['perms'] ?? [];
$path = $v->currentPath;
$initials = $v->user ? mb_strtoupper(mb_substr(trim((string) $v->user['display_name']), 0, 1) . (mb_substr((string) (explode(' ', trim((string) $v->user['display_name']))[1] ?? ''), 0, 1))) : '';
$on = static fn (bool $x): string => $x ? ' active' : '';
// Onglets de l'enfant : [visible, chemin relatif, libellé, icône]
$tabs = $cur ? [
    [true, '', 'Tableau de bord', 'home'],
    [!empty($perm['portal.followups.view']), '/followups', 'Suivi & Interventions', 'clipboard'],
    [!empty($perm['portal.appointments.view']), '/appointments', 'Rendez-vous', 'calendar'],
    [!empty($perm['portal.documents.view']), '/documents', 'Documents', 'folder'],
    [!empty($perm['portal.documents.view']), '/reportcards', 'Bulletins', 'book'],
    [!empty($perm['portal.attendance.view']), '/attendance', 'Présences', 'check'],
    [!empty($perm['portal.messages.use']), '/messages', 'Messages', 'chat'],
    [!empty($perm['portal.boarding.view']), '/boarding', 'Internat', 'bed'],
    [!empty($perm['portal.support.view']), '/support', 'Soutien scolaire', 'puzzle'],
    [!empty($perm['portal.leisure.view']), '/leisure', 'Loisirs', 'ball'],
    [!empty($perm['portal.coaching.view']) || !empty($perm['portal.coaching.register']), '/coaching', 'Coaching parental', 'heart'],
    [!empty($perm['portal.intervention.view']), '/interventions', 'Interventions scolaires', 'graduation'],
    [!empty($perm['portal.invoices.view']), '/invoices', 'Factures', 'wallet'],
    [true, '/requests', 'Demandes', 'mail'],
] : [];
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#14602b">
<link rel="manifest" href="/manifest.webmanifest">
<link rel="icon" href="/assets/img/icon-192.png" type="image/png">
<title><?= e($title ?? 'Espace parent') ?> — CESPSY</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="<?= e(asset('/assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body class="app-parent">
<div class="parent-app">
<header class="pa-bar no-print">
  <button class="btn btn-icon" type="button" data-bs-toggle="offcanvas" data-bs-target="#parentMenu" aria-controls="parentMenu" aria-label="Ouvrir le menu"><?= icon('menu', 28) ?></button>
  <a class="pa-brand" href="/portal"><img src="/assets/img/logo.jpg" alt="" width="46" height="45"><span><strong>CESPSY</strong><small>Cellule d'Éducation et de Suivi Psychologique</small></span></a>
  <?php $size = 26; require __DIR__ . '/partials/bell.php'; ?>
  <span class="pa-avatar" aria-hidden="true"><?= e($initials) ?></span>
</header>

<?php if ($hero): ?>
<section class="pa-hero">
  <div class="pa-hero-text">
    <h1><?= icon('users', 34) ?> Espace Parents</h1>
    <p>Suivi, échanges et accompagnement de mon (mes) enfant(s)</p>
    <span class="pa-underline"></span>
  </div>
</section>
<?php endif; ?>

<main class="pa-main">
  <?php foreach ($v->flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <?php // La rangée d'onglets se place au repère <!--pa-tabs--> de la page (sous « Mes enfants »), sinon en haut.
  ob_start(); ?>
  <?php if ($tabs !== [] && isset($link)): ?>
    <nav aria-label="Navigation de l'enfant" class="pa-tabs no-print">
      <?php foreach ($tabs as [$ok, $rel, $label, $ico]): if ($ok): $href = $base . $rel; $isActive = $rel === '' ? $path === $base : str_starts_with($path, $href); ?>
        <a class="pa-tab<?= $on($isActive) ?>" href="<?= e($href) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><?= icon($ico, 24) ?><span><?= e($label) ?></span></a>
      <?php endif; endforeach; ?>
    </nav>
  <?php endif; ?>
  <?php $tabsHtml = (string) ob_get_clean();
  if (str_contains($content, '<!--pa-tabs-->')) { $content = str_replace('<!--pa-tabs-->', $tabsHtml, $content); } else { echo $tabsHtml; } ?>
  <?php if (!$hero): ?><h1 class="h4 mb-3"><?= e($title ?? '') ?></h1><?php endif; ?>
  <?= $content ?>
</main>

<?php if ($v->user): ?>
<nav class="pa-bottom no-print" aria-label="Navigation principale">
  <a class="<?= trim($on($path === '/portal' || ($base !== null && $path === $base))) ?>" href="/portal"><?= icon('home', 26) ?><span>Accueil</span></a>
  <?php if ($base !== null && !empty($perm['portal.followups.view'])): ?><a class="<?= trim($on(str_starts_with($path, $base . '/followups'))) ?>" href="<?= e($base) ?>/followups"><?= icon('chart', 26) ?><span>Suivi</span></a><?php endif; ?>
  <?php if ($base !== null && !empty($perm['portal.appointments.view'])): ?><a class="<?= trim($on(str_starts_with($path, $base . '/appointments'))) ?>" href="<?= e($base) ?>/appointments"><?= icon('calendar', 26) ?><span>Rendez-vous</span></a><?php endif; ?>
  <?php if ($base !== null && !empty($perm['portal.messages.use'])): ?><a class="position-relative<?= $on(str_starts_with($path, $base . '/messages')) ?>" href="<?= e($base) ?>/messages"><?= icon('chat', 26) ?><?php if (!empty($summary['unread'])): ?><span class="badge-dot"><?= (int) $summary['unread'] ?></span><?php endif; ?><span>Messages</span></a><?php endif; ?>
  <button type="button" data-bs-toggle="offcanvas" data-bs-target="#parentMenu" aria-controls="parentMenu"><?= icon('user', 26) ?><span>Profil</span></button>
</nav>
<?php endif; ?>
</div>

<div class="offcanvas offcanvas-end pa-menu" tabindex="-1" id="parentMenu" aria-labelledby="parentMenuTitle">
  <div class="offcanvas-header">
    <h2 class="h6 mb-0" id="parentMenuTitle"><?= e($v->user['display_name'] ?? 'Mon compte') ?></h2>
    <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Fermer"></button>
  </div>
  <div class="offcanvas-body">
    <?php if ($kids !== []): ?>
      <div class="small text-uppercase text-muted mb-1">Mes enfants</div>
      <ul class="list-unstyled mb-3"><?php foreach ($kids as $k): ?><li><a class="pa-menu-link" href="/portal/children/<?= e($k['uuid']) ?>"><?= icon('user', 18) ?> <?= e($k['first_name'] . ' ' . $k['last_name']) ?></a></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <ul class="list-unstyled mb-3">
      <li><a class="pa-menu-link" href="/notifications"><?= icon('bell', 18) ?> Notifications<?= $v->unread > 0 ? ' (' . (int) $v->unread . ')' : '' ?></a></li>
      <li><a class="pa-menu-link" href="/portal/whatsapp"><?= icon('phone', 18) ?> WhatsApp</a></li>
      <li><a class="pa-menu-link" href="/security/2fa"><?= icon('shield', 18) ?> Double authentification</a></li>
      <li><a class="pa-menu-link" href="/password/change"><?= icon('lock', 18) ?> Mot de passe</a></li>
    </ul>
    <form method="post" action="/logout" class="m-0"><?= $v->csrfField() ?><button class="btn btn-outline-primary w-100" type="submit"><?= icon('logout', 18) ?> Déconnexion</button></form>
  </div>
</div>
<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('/assets/js/app.js')) ?>"></script>
<script src="/assets/js/pwa.js"></script>
</body>
</html>
