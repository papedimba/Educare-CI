<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'actualites'; $bannerTitle = 'Actualités'; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<?php foreach ($news as $n): ?>
  <div class="card mb-2"><div class="card-body">
    <div class="small text-muted"><?= e(substr((string) $n['published_at'], 0, 10)) ?></div>
    <h2 class="h6"><a href="/site/actualites/<?= e($n['slug']) ?>"><?= e($n['title']) ?></a></h2>
    <p class="small mb-0"><?= e($n['summary']) ?></p>
  </div></div>
<?php endforeach; ?>
<?php if ($news === []): ?><div class="alert alert-light border">Aucune actualité pour le moment.</div><?php endif; ?>
</div>
