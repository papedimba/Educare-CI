<?php foreach ($rows as $b): ?>
<div class="card mb-2"><div class="card-body">
  <h2 class="h6"><?= e($b['year_label']) ?> — <?= e($b['period']) ?></h2>
  <div class="small text-muted">Publié le <?= e(App\Core\Time::local($b['published_at'])) ?></div>
  <?php if ($b['appreciation'] !== ''): ?><div class="mt-2 pre-wrap"><?= e($b['appreciation']) ?></div><?php endif; ?>
</div></div>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="text-muted">Aucun bulletin publié.</p><?php endif; ?>
