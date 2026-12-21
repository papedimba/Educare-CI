<?php $st = ['' => 'Toutes', 'BROUILLON' => 'Brouillons', 'EMISE' => 'Émises', 'IMPAYEES' => 'Impayées', 'ANNULEE' => 'Annulées']; ?>
<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-md-3"><label class="form-label" for="status">État</label><select class="form-select" id="status" name="status"><?php foreach ($st as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="q">Payeur ou numéro</label><input class="form-control" id="q" name="q" value="<?= e($q) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Filtrer</button></div>
  <?php if ($v->can('billing.manage')): ?><div class="col-md-3 text-md-end"><a class="btn btn-ec" href="/finance/invoices/new">Nouvelle facture</a></div><?php endif; ?>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Numéro</th><th>Type</th><th>Payeur</th><th>État</th><th>Échéance</th><th class="text-end">Total</th><th class="text-end">Reste dû</th><th></th></tr></thead><tbody>
<?php foreach ($invoices as $i): $late = $i['status'] === 'EMISE' && $i['kind'] === 'FACTURE' && (int) $i['balance'] > 0 && $i['due_date'] !== null && $i['due_date'] < gmdate('Y-m-d'); ?>
<tr><td><?= e($i['number'] ?? 'Brouillon') ?></td><td><?= e($i['kind'] === 'AVOIR' ? 'Avoir' : 'Facture') ?></td><td><?= e($i['payer_name']) ?></td><td><?= e($i['status']) ?><?= $late ? ' <span class="badge text-bg-danger">En retard</span>' : '' ?></td><td><?= e(fr_day($i['due_date']) ?? '') ?></td>
<td class="text-end"><?= e(\App\Core\Money::format((int) $i['total'])) ?></td><td class="text-end"><?= $i['kind'] === 'FACTURE' && $i['status'] === 'EMISE' ? e(\App\Core\Money::format((int) $i['balance'])) : '' ?></td>
<td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/finance/invoices/<?= e($i['uuid']) ?>">Ouvrir</a></td></tr>
<?php endforeach; ?>
<?php if ($invoices === []): ?><tr><td colspan="8" class="text-center text-muted">Aucune facture.</td></tr><?php endif; ?>
</tbody></table></div>
