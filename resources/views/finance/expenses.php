<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<?php if ($v->can('expenses.create')): ?>
<form method="post" action="/finance/expenses" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="col-md-3"><label class="form-label" for="supplier">Fournisseur</label><select class="form-select" id="supplier" name="supplier" required><?php foreach ($suppliers as $s): ?><option value="<?= e($s['uuid']) ?>"><?= e($s['name'] . ' (' . $s['antenne_name'] . ')') ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="category">Catégorie</label><select class="form-select" id="category" name="category"><?php foreach ($categories as $k => $c): ?><option value="<?= e($k) ?>"><?= e($c[0]) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="expense_date">Date</label><input class="form-control" type="date" id="expense_date" name="expense_date" value="<?= e(gmdate('Y-m-d')) ?>" required></div>
  <div class="col-md-2"><label class="form-label" for="amount">Montant (FCFA)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-2"><label class="form-label" for="reference">N° pièce</label><input class="form-control" id="reference" name="reference" maxlength="80"></div>
  <div class="col-md-10"><label class="form-label" for="description">Description</label><input class="form-control" id="description" name="description" maxlength="255" required></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Saisir</button></div>
</form>
<?php endif; ?>
<form method="get" class="mb-3"><label class="form-label" for="status">État</label> <select class="form-select d-inline w-auto" id="status" name="status"><option value="">Tous</option><?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select> <button class="btn btn-outline-secondary" type="submit">Filtrer</button></form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date</th><th>Fournisseur</th><th>Description</th><th>État</th><th class="text-end">Montant</th><th></th></tr></thead><tbody>
<?php foreach ($expenses as $x): ?><tr><td><?= e(fr_day($x['expense_date'])) ?></td><td><?= e($x['supplier_name']) ?></td><td><?= e($x['description']) ?></td><td><?= e($statuses[$x['status']] ?? $x['status']) ?></td><td class="text-end"><?= e($M((int) $x['amount'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/finance/expenses/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
<?php if ($expenses === []): ?><tr><td colspan="6" class="text-center text-muted">Aucune dépense.</td></tr><?php endif; ?>
</tbody></table></div>
