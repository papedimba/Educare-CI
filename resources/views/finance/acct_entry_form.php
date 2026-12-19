<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); ?>
<?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
<form method="post" action="/finance/accounting/entries" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="entry_date">Date</label><input class="form-control" type="date" id="entry_date" name="entry_date" value="<?= e($f('entry_date') ?: gmdate('Y-m-d')) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $f('antenne') === $a['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="label">Libellé</label><input class="form-control" id="label" name="label" maxlength="200" value="<?= e($f('label')) ?>" required></div>
  <?php for ($n = 0; $n < 4; $n++): $l = $in['lines'][$n] ?? []; ?>
  <div class="col-md-5"><label class="form-label" for="a<?= $n ?>">Compte</label><select class="form-select" id="a<?= $n ?>" name="lines[<?= $n ?>][account]"><option value="">—</option><?php foreach ($accounts as $a): ?><option value="<?= e($a['code']) ?>"<?= ($l['account'] ?? '') === $a['code'] ? ' selected' : '' ?>><?= e($a['code'] . ' ' . $a['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="d<?= $n ?>">Débit</label><input class="form-control" id="d<?= $n ?>" name="lines[<?= $n ?>][debit]" inputmode="numeric" value="<?= e((string) ($l['debit'] ?? '')) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="c<?= $n ?>">Crédit</label><input class="form-control" id="c<?= $n ?>" name="lines[<?= $n ?>][credit]" inputmode="numeric" value="<?= e((string) ($l['credit'] ?? '')) ?>"></div>
  <div class="col-md-1"></div>
  <?php endfor; ?>
  <div class="col-12"><button class="btn btn-ec" type="submit">Valider l'écriture</button> <span class="form-text">Débit = crédit obligatoire. Une fois validée, l'écriture ne peut plus être modifiée.</span></div>
</form>
