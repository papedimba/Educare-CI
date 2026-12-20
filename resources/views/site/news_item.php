<?php /** @var App\Core\View $v */ ?>
<div class="container py-4">
<p><a href="/site/actualites" class="small">← Actualités</a></p>
<h1 class="h3"><?= e($item['title']) ?></h1>
<div class="small text-muted mb-3"><?= e(substr((string) $item['published_at'], 0, 10)) ?></div>
<div class="pre-wrap"><?= e($item['body']) ?></div>
</div>
