<?php if ($v->can('suppliers.manage')): ?>
<form method="post" action="/finance/suppliers" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="name">Nom</label><input class="form-control" id="name" name="name" maxlength="160" required></div>
  <div class="col-md-3"><label class="form-label" for="contact">Contact</label><input class="form-control" id="contact" name="contact" maxlength="160"></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Ajouter</button></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table"><thead><tr><th>Nom</th><th>Antenne</th><th>Contact</th></tr></thead><tbody>
<?php foreach ($suppliers as $s): ?><tr><td><?= e($s['name']) ?></td><td><?= e($s['antenne_name']) ?></td><td><?= e($s['contact'] ?? '') ?></td></tr><?php endforeach; ?>
<?php if ($suppliers === []): ?><tr><td colspan="3" class="text-center text-muted">Aucun fournisseur.</td></tr><?php endif; ?>
</tbody></table></div>
