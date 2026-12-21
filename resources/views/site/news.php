<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'actualites'; $bannerTitle = 'Actualités'; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<?php $news = $list['items']; foreach ($news as $n): ?>
  <a class="news-card mb-3" href="/site/actualites/<?= e($n['slug']) ?>">
    <?php if ($n['cover_src']): ?><img src="<?= e($n['cover_src']) ?>" alt="<?= e($n['cover_alt']) ?>" width="120" height="90" loading="lazy"><?php endif; ?>
    <div><div class="date"><?= icon('calendar', 14) ?> <?= e(fr_date((string) $n['published_at'])) ?></div>
    <h2 class="h6 mt-1 mb-1"><?= e($n['title']) ?></h2>
    <p class="small mb-0"><?= e($n['summary']) ?></p></div>
  </a>
<?php endforeach; ?>
<?php if ($list['pages'] > 1): ?>
  <nav class="d-flex justify-content-between align-items-center gap-2 mt-4" aria-label="Pages d'actualités">
    <?php if ($list['page'] > 1): ?><a class="btn btn-outline-primary btn-pill" href="/site/actualites?page=<?= (int) $list['page'] - 1 ?>">← Plus récentes</a><?php else: ?><span></span><?php endif; ?>
    <span class="small text-secondary">Page <?= (int) $list['page'] ?> sur <?= (int) $list['pages'] ?></span>
    <?php if ($list['page'] < $list['pages']): ?><a class="btn btn-outline-primary btn-pill" href="/site/actualites?page=<?= (int) $list['page'] + 1 ?>">Plus anciennes →</a><?php else: ?><span></span><?php endif; ?>
  </nav>
<?php endif; ?>
<?php if ($news === []): ?><div class="alert alert-light border">Aucune actualité pour le moment.</div><?php endif; ?>
</div>
