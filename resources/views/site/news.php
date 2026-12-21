<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'actualites'; $bannerTitle = 'Actualités'; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<?php foreach ($news as $n): ?>
  <a class="news-card mb-3" href="/site/actualites/<?= e($n['slug']) ?>">
    <?php if ($n['cover_src']): ?><img src="<?= e($n['cover_src']) ?>" alt="<?= e($n['cover_alt']) ?>" width="120" height="90" loading="lazy"><?php endif; ?>
    <div><div class="date"><?= icon('calendar', 14) ?> <?= e(fr_date((string) $n['published_at'])) ?></div>
    <h2 class="h6 mt-1 mb-1"><?= e($n['title']) ?></h2>
    <p class="small mb-0"><?= e($n['summary']) ?></p></div>
  </a>
<?php endforeach; ?>
<?php if ($news === []): ?><div class="alert alert-light border">Aucune actualité pour le moment.</div><?php endif; ?>
</div>
