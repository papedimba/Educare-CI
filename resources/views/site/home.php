<?php /** @var App\Core\View $v */ ?>
<section class="site-hero rounded p-4 p-md-5 mb-4">
  <h1 class="h2"><?= e($doc['title'] ?? 'Bienvenue') ?></h1>
  <?php if ($doc): ?><div class="pre-wrap"><?= e($doc['body']) ?></div><?php else: ?><p class="mb-0">Contenu à venir.</p><?php endif; ?>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <a class="btn btn-light" href="/site/formulaires/preinscription">Demande de préinscription</a>
    <a class="btn btn-outline-light" href="/site/formulaires/rendez-vous">Demander un rendez-vous</a>
  </div>
</section>
<?php if ($news !== []): ?>
<h2 class="h5">Dernières actualités</h2>
<div class="row g-3 mb-3">
  <?php foreach ($news as $n): ?>
    <div class="col-md-4"><div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= e(substr((string) $n['published_at'], 0, 10)) ?></div>
      <h3 class="h6"><a href="/site/actualites/<?= e($n['slug']) ?>"><?= e($n['title']) ?></a></h3>
      <p class="small mb-0"><?= e($n['summary']) ?></p>
    </div></div></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
