<?php if ($admission === null): ?>
  <div class="alert alert-light border">Votre enfant n'a pas d'admission à l'internat.</div>
<?php else: ?>
  <div class="card mb-3"><div class="card-body small">Internat depuis le <?= e(fr_day($admission['start_date'])) ?><?= $admission['status'] === 'ENDED' ? ' · sortie le ' . e((string) $admission['end_date']) : ' · en cours' ?></div></div>
  <?php if ($reports !== []): ?>
  <h2 class="h6">Rapports de l'internat</h2>
  <?php foreach ($reports as $rp): ?>
    <div class="card mb-3"><div class="card-header small">Période du <?= e($rp['period_start']) ?> au <?= e($rp['period_end']) ?></div><div class="card-body">
      <?php foreach (App\Services\Boarding\BoardingReportService::FIELDS as $k => $label): if ($rp['content'][$k] === '') { continue; } ?>
        <h3 class="h6"><?= e($label) ?></h3><p class="pre-wrap"><?= e($rp['content'][$k]) ?></p>
      <?php endforeach; ?></div></div>
  <?php endforeach; ?>
  <?php endif; ?>
  <h2 class="h6">Informations partagées par l'équipe</h2>
  <div class="list-group mb-3">
    <?php foreach ($entries as $e): ?>
      <div class="list-group-item"><span class="badge text-bg-secondary"><?= e($kinds[$e['kind']] ?? $e['kind']) ?></span> <span class="small text-muted"><?= e(fr_day($e['entry_date'])) ?></span>
        <div class="pre-wrap mt-1"><?= e($e['text']) ?></div></div>
    <?php endforeach; ?>
    <?php if ($entries === []): ?><div class="list-group-item text-muted">Rien de partagé pour le moment.</div><?php endif; ?>
  </div>
  <h2 class="h6">Présences de nuit (30 jours)</h2>
  <p><?php foreach ($nights as $n): ?><span class="badge text-bg-<?= $n['status'] === 'PRESENT' ? 'success' : 'secondary' ?> me-1"><?= e(fr_day($n['night_date']) . ' ' . ($nightLabels[$n['status']] ?? $n['status'])) ?></span><?php endforeach; ?><?= $nights === [] ? '<span class="text-muted">Aucune.</span>' : '' ?></p>
<?php endif; ?>
