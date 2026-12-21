<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<?php if ($canManage): ?>
<form method="post" action="/hr/contracts" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="user">Personne</label><select class="form-select" id="user" name="user" required><?php foreach ($staff as $s): ?><option value="<?= e($s['uuid']) ?>"><?= e($s['display_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="contract_type">Type</label><select class="form-select" id="contract_type" name="contract_type"><?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="position">Poste</label><input class="form-control" id="position" name="position" maxlength="120" required></div>
  <div class="col-md-3"><label class="form-label" for="base_salary">Salaire brut mensuel (FCFA)</label><input class="form-control" id="base_salary" name="base_salary" inputmode="numeric" required></div>
  <div class="col-md-3"><label class="form-label" for="start_date">Début</label><input class="form-control" type="date" id="start_date" name="start_date" required></div>
  <div class="col-md-3"><label class="form-label" for="end_date">Fin (obligatoire pour un CDD)</label><input class="form-control" type="date" id="end_date" name="end_date"></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Enregistrer le contrat</button></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Personne</th><th>Poste</th><th>Type</th><th>Antenne</th><th>Période</th><th class="text-end">Brut mensuel</th><th>État</th><th></th></tr></thead><tbody>
<?php foreach ($contracts as $c): ?><tr><td><?= e($c['display_name']) ?></td><td><?= e($c['position']) ?></td><td><?= e($types[$c['contract_type']] ?? $c['contract_type']) ?></td><td><?= e($c['antenne_name']) ?></td><td><?= e(fr_day($c['start_date'])) ?> → <?= e(fr_day($c['end_date']) ?? '…') ?></td><td class="text-end"><?= e($M((int) $c['base_salary'])) ?></td><td><?= e($c['status']) ?></td>
<td class="text-end"><?php if ($canManage && $c['status'] === 'ACTIF'): ?><form method="post" action="/hr/contracts/<?= e($c['uuid']) ?>/end" class="d-flex gap-1" data-confirm="Terminer ce contrat ?"><?= $v->csrfField() ?><input class="form-control form-control-sm" type="date" name="end_date" value="<?= e(gmdate('Y-m-d')) ?>" aria-label="Date de fin"><button class="btn btn-sm btn-outline-danger" type="submit">Terminer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if ($contracts === []): ?><tr><td colspan="8" class="text-center text-muted">Aucun contrat.</td></tr><?php endif; ?>
</tbody></table></div>
