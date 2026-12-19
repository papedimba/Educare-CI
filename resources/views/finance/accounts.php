<?php if ($v->can('treasury.manage')): ?>
<form method="post" action="/finance/accounts" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="type">Type</label><select class="form-select" id="type" name="type"><?php foreach ($types as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t[0]) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="name">Nom</label><input class="form-control" id="name" name="name" maxlength="120" required></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Créer</button></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nom</th><th>Type</th><th>Antenne</th><th class="text-end">Solde</th></tr></thead><tbody>
<?php foreach ($accounts as $a): ?><tr><td><?= e($a['name']) ?></td><td><?= e($types[$a['type']][0] ?? $a['type']) ?></td><td><?= e($a['antenne_name']) ?></td><td class="text-end"><?= e(\App\Core\Money::format((int) $a['balance'])) ?></td></tr><?php endforeach; ?>
<?php if ($accounts === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun compte financier.</td></tr><?php endif; ?>
</tbody></table></div>
