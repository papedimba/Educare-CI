<?php if ($meetings !== []): ?>
<h2 class="h5">Réunions des parents</h2>
<?php foreach ($meetings as $m): ?>
<div class="card mb-2"><div class="card-body">
  <h3 class="h6 mb-1"><?= e($m['title']) ?><?php if ($m['status'] === 'ANNULEE'): ?> <span class="badge text-bg-secondary">Annulée</span><?php endif; ?></h3>
  <p class="mb-1"><?= e(fr_dt($m['starts_at'])) ?> – <?= e(fr_hm($m['ends_at'])) ?><?= $m['location'] !== '' ? ' · ' . e($m['location']) : '' ?></p>
  <?php if ($m['description'] !== ''): ?><p class="mb-2"><?= nl2br(e($m['description'])) ?></p><?php endif; ?>
  <?php if ($m['status'] === 'PLANIFIEE' && $m['starts_at'] > gmdate('Y-m-d H:i:s')): ?>
  <form method="post" action="/portal/children/<?= e($link['uuid']) ?>/meetings/<?= e($m['uuid']) ?>" class="d-flex flex-wrap gap-2"><?= $v->csrfField() ?>
    <button class="btn btn-sm <?= $m['response'] === 'OUI' ? 'btn-success' : 'btn-outline-success' ?>" name="response" value="OUI" type="submit">Je viendrai</button>
    <button class="btn btn-sm <?= $m['response'] === 'NON' ? 'btn-secondary' : 'btn-outline-secondary' ?>" name="response" value="NON" type="submit">Je ne viendrai pas</button>
  </form>
  <?php endif; ?>
</div></div>
<?php endforeach; ?>
<h2 class="h5 mt-4">Mes rendez-vous</h2>
<?php endif; ?>
<table class="table table-sm"><thead><tr><th>Quand</th><th>Type</th><th>Statut</th></tr></thead><tbody>
<?php $kinds = ['REUNION_PARENTS' => 'Réunion avec les parents', 'BILAN' => 'Bilan']; $st = ['DEMANDE' => 'En attente de confirmation', 'CONFIRME' => 'Confirmé', 'REALISE' => 'Réalisé'];
foreach ($rows as $a): ?>
<tr><td><?= e(fr_dt($a['starts_at'])) ?></td><td><?= e($kinds[$a['kind']] ?? $a['kind']) ?></td><td><?= e($st[$a['status']] ?? $a['status']) ?></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="3" class="text-muted">Aucun rendez-vous.</td></tr><?php endif; ?>
</tbody></table>
<?php if ($link['perms']['portal.appointments.request']): ?><a class="btn btn-sm btn-primary" href="/portal/children/<?= e($link['uuid']) ?>/requests">Demander un rendez-vous</a><?php endif; ?>
