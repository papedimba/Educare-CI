<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<form method="post" action="/planning/leaves" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="kind">Type</label><select class="form-select<?= $inv('kind') ?>" id="kind" name="kind"><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"<?= $f('kind') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="from_date">Du</label><input class="form-control<?= $inv('from_date') ?>" type="date" id="from_date" name="from_date" value="<?= e($f('from_date')) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="to_date">Au</label><input class="form-control<?= $inv('to_date') ?>" type="date" id="to_date" name="to_date" value="<?= e($f('to_date')) ?>" required></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Demander</button></div>
  <?php if ($errors): ?><div class="col-12"><div class="alert alert-danger mb-0"><?= e(implode(' ', $errors)) ?></div></div><?php endif; ?>
  <div class="col-12 form-text">Aucun motif médical n'est demandé : indiquez seulement le type.</div>
</form>
<?php if ($pending): ?>
<h2 class="h5">Demandes à traiter</h2>
<div class="table-responsive mb-4"><table class="table align-middle"><thead><tr><th>Personne</th><th>Type</th><th>Période</th><th></th></tr></thead><tbody>
<?php foreach ($pending as $l): ?><tr><td><?= e($l['display_name']) ?></td><td><?= e($kinds[$l['kind']] ?? $l['kind']) ?></td><td><?= e(fr_day($l['from_date'])) ?> → <?= e(fr_day($l['to_date'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/planning/leaves/<?= e($l['uuid']) ?>">Examiner</a></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<h2 class="h5">Mes demandes</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Type</th><th>Période</th><th>État</th><th></th></tr></thead><tbody>
<?php foreach ($mine as $l): ?><tr><td><?= e($kinds[$l['kind']] ?? $l['kind']) ?></td><td><?= e(fr_day($l['from_date'])) ?> → <?= e(fr_day($l['to_date'])) ?></td><td><?= e($statuses[$l['status']] ?? $l['status']) ?></td>
  <td class="text-end"><?php if (in_array($l['status'], ['DEMANDE', 'APPROUVE'], true) && $l['to_date'] >= gmdate('Y-m-d')): ?><form method="post" action="/planning/leaves/<?= e($l['uuid']) ?>/cancel" data-confirm="Annuler cette demande ?" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if ($mine === []): ?><tr><td colspan="4" class="text-center text-muted">Aucune demande.</td></tr><?php endif; ?>
</tbody></table></div>
