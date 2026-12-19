<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<div class="alert alert-warning">Paie simplifiée : les retenues et charges sont <strong>saisies</strong>, aucun barème fiscal ou social n'est calculé. À faire valider avant tout usage réel.</div>
<?php if ($canPrepare): ?>
<form method="post" action="/hr/payroll" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-4"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="period">Période (AAAA-MM)</label><input class="form-control" id="period" name="period" value="<?= e(gmdate('Y-m')) ?>" pattern="\d{4}-\d{2}" required></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Ouvrir la paie</button></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Période</th><th>Antenne</th><th>État</th><th class="text-end">Net à payer</th><th></th></tr></thead><tbody>
<?php foreach ($runs as $x): ?><tr><td><?= e($x['period']) ?></td><td><?= e($x['antenne_name']) ?></td><td><?= e($statuses[$x['status']] ?? $x['status']) ?></td><td class="text-end"><?= e($M((int) $x['total_net'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/hr/payroll/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
<?php if ($runs === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune paie.</td></tr><?php endif; ?>
</tbody></table></div>
