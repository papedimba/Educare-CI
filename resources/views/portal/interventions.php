<?php if ($reports === []): ?>
  <div class="alert alert-light border">Aucun compte rendu d'intervention scolaire partagé pour le moment.</div>
<?php endif; ?>
<?php foreach ($reports as $x): ?>
  <div class="card mb-3"><div class="card-header"><?= e($x['title']) ?> · <?= e($x['partner_name']) ?> · <?= e(fr_day($x['mission_date'])) ?></div><div class="card-body">
    <h2 class="h6">Déroulement</h2><div class="pre-wrap mb-2"><?= e($x['summary']) ?></div>
    <?php if ($x['followup'] !== ''): ?><h2 class="h6">Suites à donner</h2><div class="pre-wrap"><?= e($x['followup']) ?></div><?php endif; ?>
  </div></div>
<?php endforeach; ?>
