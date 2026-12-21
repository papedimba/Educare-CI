<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'actualites'; $bannerTitle = (string) $item['title']; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<p><a href="/site/actualites" class="small">← Actualités</a></p>
<div class="small text-muted mb-3"><?= icon('calendar', 14) ?> <?= e(fr_date((string) $item['published_at'])) ?></div>
<?php if ($item['cover_src']): ?><figure class="rich-figure"><img src="<?= e($item['cover_src']) ?>" alt="<?= e($item['cover_alt']) ?>" loading="eager"></figure><?php endif; ?>
<?= rich_text((string) $item['body']) ?>
</div>
