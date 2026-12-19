<div class="row g-3 mb-4">
  <?php if (isset($stats['antennes'])): ?>
  <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Antennes</div><div class="display-6"><?= e($stats['antennes']) ?></div></div></div></div>
  <?php endif; ?>
  <?php if (isset($stats['users'])): ?>
  <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><div class="text-muted small">Utilisateurs</div><div class="display-6"><?= e($stats['users']) ?></div></div></div></div>
  <?php endif; ?>
  <?php foreach (['children' => 'Enfants (dossiers)', 'inscrits' => 'Inscrits', 'preinscrits' => 'En préinscription / évaluation / attente'] as $k => $l): if (isset($stats[$k])): ?>
  <div class="col-6 col-md-3"><div class="card stat-card"><div class="card-body"><div class="text-muted small"><?= e($l) ?></div><div class="display-6"><?= e($stats[$k]) ?></div></div></div></div>
  <?php endif; endforeach; ?>
</div>
<div class="card"><div class="card-body">
  <h2 class="h6">Votre périmètre</h2>
  <?php if ($antennes === []): ?>
    <p class="text-muted mb-0">Aucune antenne n'est rattachée à votre compte.</p>
  <?php else: ?>
    <p class="mb-0"><?= e(implode(', ', $antennes)) ?></p>
  <?php endif; ?>
</div></div>
