<?php /** @var App\Core\View $v */
$id = $identity ?? require __DIR__ . '/site/_identity.php';
$cur = $v->currentPath;
$act = static fn (string $p, bool $exact = false): string => ($exact ? $cur === $p : str_starts_with($cur, $p)) ? ' active' : '';
?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#14602b">
<link rel="icon" href="/assets/img/icon-192.png" type="image/png">
<title><?= e($title ?? 'Accueil') ?> — CESPSY</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="<?= e(asset('/assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="site-topline d-none d-md-block"><div class="container d-flex flex-wrap justify-content-between gap-2 py-1">
  <span><?php foreach (['pin' => 'address', 'phone' => 'phone', 'mail' => 'email'] as $ico => $k): if ($id[$k] !== ''): ?><?= icon($ico, 14) ?> <?= e($id[$k]) ?> &nbsp; <?php endif; endforeach; ?></span>
  <?php require __DIR__ . '/site/_social.php'; ?>
</div></div>
<header class="site-header">
  <div class="container d-flex flex-wrap align-items-center justify-content-between gap-2 py-2">
    <a class="site-brand" href="/site"><img src="/assets/img/logo.jpg" alt="" width="56" height="55"><span><strong>CESPSY</strong><small>Cellule d'Éducation et de Suivi Psychologique</small></span></a>
    <button class="btn btn-outline-primary d-lg-none" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav" aria-controls="siteNav" aria-expanded="false" aria-label="Menu"><?= icon('menu', 20) ?></button>
    <nav class="collapse d-lg-flex align-items-center gap-lg-1 site-nav" id="siteNav" aria-label="Navigation du site">
      <?php foreach ($menu as $m): ?>
        <?php if ($m['children'] === []): ?>
      <a class="nav-link<?= $act($m['url'], $m['url'] === '/site') ?>" href="<?= e($m['url']) ?>"><?= e($m['label']) ?></a>
        <?php else: $open = false; foreach ($m['children'] as $c) { $open = $open || $act($c['url']) !== ''; } ?>
      <div class="dropdown">
        <a class="nav-link dropdown-toggle<?= $open ? ' active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><?= e($m['label']) ?></a>
        <ul class="dropdown-menu">
          <?php foreach ($m['children'] as $c): ?><li><a class="dropdown-item<?= $act($c['url']) ?>" href="<?= e($c['url']) ?>"><?= e($c['label']) ?></a></li><?php endforeach; ?>
        </ul>
      </div>
        <?php endif; ?>
      <?php endforeach; ?>
      <a class="btn btn-primary btn-pill ms-lg-2 mt-2 mt-lg-0" href="/login"><?= icon('user', 16) ?> Espace Application</a>
    </nav>
  </div>
</header>
<main class="site-main">
  <?php $flashes = $v->flashes(); if ($flashes !== []): ?><div class="container pt-3"><?php foreach ($flashes as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
  <?php endforeach; ?></div><?php endif; ?>
  <?= $content ?>
</main>
<footer class="site-footer mt-5">
  <div class="container py-4">
    <div class="row g-4">
      <div class="col-md-5"><div class="d-flex align-items-center gap-2 mb-2"><img src="/assets/img/logo.jpg" alt="" width="44" height="44" class="brand-logo"><strong class="fs-5">CESPSY</strong></div>
        <p class="small mb-0">Cellule d'Éducation et de Suivi Psychologique. Accompagner chaque enfant vers son plein potentiel.</p></div>
      <div class="col-md-3"><div class="fw-semibold mb-2">Démarches</div>
        <ul class="list-unstyled small mb-0"><li><a href="/site/formulaires/preinscription">Demande de préinscription</a></li><li><a href="/site/formulaires/rendez-vous">Demander un rendez-vous</a></li><li><a href="/site/formulaires/contact">Nous contacter</a></li></ul></div>
      <div class="col-md-4"><div class="fw-semibold mb-2">Contact</div>
        <ul class="list-unstyled small mb-0"><?php foreach (['address', 'phone', 'email'] as $k): if ($id[$k] !== ''): ?><li><?= e($id[$k]) ?></li><?php endif; endforeach; ?></ul></div>
    </div>
    <div class="d-md-none mt-3"><?php require __DIR__ . '/site/_social.php'; ?></div>
    <?php if (!empty($legal)): ?><ul class="list-inline small mt-3 mb-0 footer-legal"><?php foreach ($legal as $href => $label): ?><li class="list-inline-item"><a href="<?= e($href) ?>"><?= e($label) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
    <p class="small mt-3 mb-0 text-white-50">Les informations transmises par ces formulaires sont lues par le personnel habilité, ne servent qu'à vous recontacter et sont supprimées après la durée de conservation de l'établissement.</p>
  </div>
</footer>
<button type="button" class="to-top" data-to-top hidden aria-label="Retour en haut de la page"><?= icon('arrow-up', 22) ?></button>
<?php require __DIR__ . '/site/_tabbar.php'; ?>
<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset('/assets/js/app.js')) ?>"></script>
</body>
</html>
