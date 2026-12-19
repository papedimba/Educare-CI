<?php $M = static fn (int $n): string => \App\Core\Money::format($n); $draft = $run['status'] === 'BROUILLON'; ?>
<h2 class="h5">Paie <?= e($run['period']) ?> — <?= e($run['antenne_name']) ?> (<?= e($statuses[$run['status']] ?? $run['status']) ?>)</h2>
<div class="table-responsive mb-3"><table class="table align-middle"><thead><tr><th>Personne</th><th class="text-end">Brut</th><th class="text-end">Retenues</th><th class="text-end">Charges patronales</th><th class="text-end">Net</th><th></th></tr></thead><tbody>
<?php foreach ($run['lines'] as $l): ?><tr><td><?= e($l['display_name']) ?><br><small class="text-muted"><?= e($l['position']) ?></small></td>
<?php if ($draft && $canPrepare): ?><td colspan="4"><form method="post" action="/hr/payroll/<?= e($run['uuid']) ?>/lines/<?= (int) $l['id'] ?>" class="row g-1 align-items-end"><?= $v->csrfField() ?>
  <div class="col"><label class="form-label small" for="g<?= (int) $l['id'] ?>">Brut</label><input class="form-control form-control-sm" id="g<?= (int) $l['id'] ?>" name="gross" inputmode="numeric" value="<?= (int) $l['gross'] ?>"></div>
  <div class="col"><label class="form-label small" for="d<?= (int) $l['id'] ?>">Retenues</label><input class="form-control form-control-sm" id="d<?= (int) $l['id'] ?>" name="deductions" inputmode="numeric" value="<?= (int) $l['deductions'] ?>"></div>
  <div class="col"><label class="form-label small" for="e<?= (int) $l['id'] ?>">Charges</label><input class="form-control form-control-sm" id="e<?= (int) $l['id'] ?>" name="employer_charges" inputmode="numeric" value="<?= (int) $l['employer_charges'] ?>"></div>
  <div class="col-auto"><button class="btn btn-sm btn-outline-secondary" type="submit">Enregistrer</button></div></form></td><td class="text-end"><?= e($M((int) $l['net'])) ?></td>
<?php else: ?><td class="text-end"><?= e($M((int) $l['gross'])) ?></td><td class="text-end"><?= e($M((int) $l['deductions'])) ?></td><td class="text-end"><?= e($M((int) $l['employer_charges'])) ?></td><td class="text-end"><?= e($M((int) $l['net'])) ?></td><td></td><?php endif; ?></tr><?php endforeach; ?>
</tbody><tfoot><tr><th>Total</th><th class="text-end"><?= e($M((int) $run['total_gross'])) ?></th><th class="text-end"><?= e($M((int) $run['total_deductions'])) ?></th><th class="text-end"><?= e($M((int) $run['total_employer'])) ?></th><th class="text-end"><?= e($M((int) $run['total_net'])) ?></th><th></th></tr></tfoot></table></div>
<?php if ($draft && $canValidate): ?><form method="post" action="/hr/payroll/<?= e($run['uuid']) ?>/validate" data-confirm="Valider et comptabiliser cette paie ? Elle ne sera plus modifiable."><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Valider la paie</button></form>
<?php elseif ($draft): ?><p class="form-text">Validation par une autre personne que celle qui a préparé la paie.</p><?php endif; ?>
<?php if ($run['status'] === 'VALIDE' && $canPay): ?>
<form method="post" action="/hr/payroll/<?= e($run['uuid']) ?>/pay" class="row g-2 align-items-end" data-confirm="Payer les salaires depuis ce compte ?"><?= $v->csrfField() ?>
  <div class="col-md-5"><label class="form-label" for="account">Compte de paiement</label><select class="form-select" id="account" name="account"><?php foreach ($run['accounts'] as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name'] . ' — ' . $M((int) $a['balance'])) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Payer le net</button></div></form>
<?php endif; ?>
