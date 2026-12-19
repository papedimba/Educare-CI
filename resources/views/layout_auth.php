<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title ?? 'Connexion') ?> — EDUCARE CI</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css" rel="stylesheet">
</head>
<body>
<main class="container">
  <div class="auth-card">
    <div class="text-center mb-4"><span class="h2 fw-bold brand-text">EDUCARE CI</span></div>
    <?php foreach ($v->flashes() as $f): ?>
      <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <div class="card shadow-sm"><div class="card-body p-4">
      <h1 class="h5 mb-3"><?= e($title ?? '') ?></h1>
      <?= $content ?>
    </div></div>
  </div>
</main>
<script src="/assets/js/app.js"></script>
</body>
</html>
