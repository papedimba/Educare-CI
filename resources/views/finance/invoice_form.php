<?php if (!$sel): ?><div class="alert alert-warning">Aucune antenne dans votre périmètre.</div><?php else: ?>
<form method="get" class="row g-2 align-items-end mb-3"><div class="col-md-4"><label class="form-label" for="antenne_sel">Antenne</label><select class="form-select" id="antenne_sel" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $a['uuid'] === $sel['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Changer</button></div></form>
<form method="post" action="/finance/invoices" class="row g-2 align-items-end"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <input type="hidden" name="antenne" value="<?= e($sel['uuid']) ?>">
  <div class="col-md-4"><label class="form-label" for="payer">Payeur</label><select class="form-select" id="payer" name="payer" required><?php foreach ($payers as $p): ?><option value="<?= e($p['uuid']) ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="school_year">Année scolaire</label><select class="form-select" id="school_year" name="school_year"><option value="">—</option><?php foreach ($years as $y): ?><option value="<?= e($y['uuid']) ?>"><?= e($y['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="due_date">Échéance</label><input class="form-control" type="date" id="due_date" name="due_date"></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Créer le brouillon</button></div>
  <?php if ($payers === []): ?><div class="col-12 form-text">Aucun payeur dans cette antenne : créez-en un d'abord.</div><?php endif; ?>
</form>
<?php endif; ?>
