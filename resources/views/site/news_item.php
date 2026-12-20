<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'actualites'; $bannerTitle = (string) $item['title']; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<p><a href="/site/actualites" class="small">← Actualités</a></p>
<div class="small text-muted mb-3"><?= e(substr((string) $item['published_at'], 0, 10)) ?></div>
<div class="pre-wrap"><?= e($item['body']) ?></div>
</div>
