<p class="small text-muted">Seuls les écrits que l'équipe a choisi de partager avec vous sont affichés.</p>
<?php foreach ($rows as $f): ?>
<div class="card mb-2"><div class="card-body">
  <div class="small text-muted"><?= e(App\Core\Time::local($f['occurred_at'])) ?><?= (int) $f['is_read'] === 0 ? ' · <span class="badge text-bg-primary">Nouveau</span>' : '' ?></div>
  <h2 class="h6"><a href="/portal/children/<?= e($link['uuid']) ?>/followups/<?= e($f['uuid']) ?>"><?= e($f['title']) ?></a></h2>
  <div class="pre-wrap"><?= e(mb_strimwidth($f['text'], 0, 300, '…')) ?></div>
</div></div>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="text-muted">Aucun suivi partagé pour le moment.</p><?php endif; ?>
