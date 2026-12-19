<?php if ($v->can('billing.manage')): ?>
<form method="post" action="/finance/payers" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="type">Type</label><select class="form-select" id="type" name="type"><?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="name">Nom</label><input class="form-control" id="name" name="name" maxlength="160" required></div>
  <div class="col-md-2"><label class="form-label" for="contact">Contact</label><input class="form-control" id="contact" name="contact" maxlength="160"></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Ajouter</button></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nom</th><th>Type</th><th>Antenne</th><th>Contact</th></tr></thead><tbody>
<?php foreach ($payers as $p): ?><tr><td><?= e($p['name']) ?></td><td><?= e($types[$p['type']] ?? $p['type']) ?></td><td><?= e($p['antenne_name']) ?></td><td><?= e($p['contact'] ?? '') ?></td></tr><?php endforeach; ?>
<?php if ($payers === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun payeur.</td></tr><?php endif; ?>
</tbody></table></div>
