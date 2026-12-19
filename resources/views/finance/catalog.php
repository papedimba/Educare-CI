<?php if (!$validated): ?><div class="alert alert-warning">Référentiel comptable <strong>non validé par un expert-comptable</strong> : plan comptable simplifié, clôtures de période bloquées.</div><?php endif; ?>
<?php if ($v->can('catalog.manage')): ?>
<form method="post" action="/finance/catalog/services" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-2"><label class="form-label" for="code">Code</label><input class="form-control" id="code" name="code" maxlength="30" required></div>
  <div class="col-md-4"><label class="form-label" for="label">Libellé</label><input class="form-control" id="label" name="label" maxlength="160" required></div>
  <div class="col-md-3"><label class="form-label" for="category">Catégorie</label><select class="form-select" id="category" name="category"><?php foreach ($categories as $k => $l): ?><option value="<?= e((string) $k) ?>"><?= e(is_array($l) ? (string) ($l['label'] ?? $k) : (string) $l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Ajouter le service</button></div>
</form>
<form method="post" action="/finance/catalog/tariffs" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="t_service">Service</label><select class="form-select" id="t_service" name="service"><?php foreach ($services as $s): ?><option value="<?= e($s['uuid']) ?>"><?= e($s['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="t_year">Année</label><select class="form-select" id="t_year" name="school_year"><?php foreach ($years as $y): ?><option value="<?= e($y['uuid']) ?>"><?= e($y['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="t_ant">Antenne</label><select class="form-select" id="t_ant" name="antenne"><option value="">Tarif général</option><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="t_amount">Montant (FCFA)</label><input class="form-control" id="t_amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Fixer le tarif</button></div>
</form>
<?php endif; ?>
<h2 class="h5">Services</h2>
<div class="table-responsive mb-4"><table class="table align-middle"><thead><tr><th>Code</th><th>Libellé</th><th>Catégorie</th><th>Compte de produit</th></tr></thead><tbody>
<?php foreach ($services as $s): ?><tr><td><?= e($s['code']) ?></td><td><?= e($s['label']) ?></td><td><?= e($s['category']) ?></td><td><?= e($s['account_code']) ?></td></tr><?php endforeach; ?>
<?php if ($services === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun service.</td></tr><?php endif; ?>
</tbody></table></div>
<h2 class="h5">Tarifs</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Année</th><th>Service</th><th>Antenne</th><th class="text-end">Montant</th></tr></thead><tbody>
<?php foreach ($tariffs as $t): ?><tr><td><?= e($t['year_label']) ?></td><td><?= e($t['service']) ?></td><td><?= e($t['antenne_name'] ?? 'Général') ?></td><td class="text-end"><?= e(\App\Core\Money::format((int) $t['amount'])) ?></td></tr><?php endforeach; ?>
<?php if ($tariffs === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun tarif.</td></tr><?php endif; ?>
</tbody></table></div>
