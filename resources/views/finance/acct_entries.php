<?php if (!$validated): ?><div class="alert alert-warning">Référentiel comptable <strong>non validé par un expert-comptable</strong> — ces écritures ne constituent pas une comptabilité officielle.</div><?php endif; ?>
<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-md-3"><label class="form-label" for="from">Du</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="to">Au</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Filtrer</button></div>
  <div class="col-md-4 text-md-end"><?php if ($v->can('acct.post_manual')): ?><a class="btn btn-ec" href="/finance/accounting/entries/new">Écriture manuelle</a><?php endif; ?></div>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date</th><th>Journal</th><th>N°</th><th>Libellé</th><th class="text-end">Montant</th><th></th></tr></thead><tbody>
<?php foreach ($entries as $e): ?><tr><td><?= e(fr_day($e['entry_date'])) ?></td><td><?= e($e['journal']) ?></td><td><?= (int) $e['entry_no'] ?></td><td><?= e($e['label']) ?></td><td class="text-end"><?= e(\App\Core\Money::format((int) $e['total_debit'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/finance/accounting/entries/<?= e($e['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
<?php if ($entries === []): ?><tr><td colspan="6" class="text-center text-muted">Aucune écriture.</td></tr><?php endif; ?>
</tbody></table></div>
