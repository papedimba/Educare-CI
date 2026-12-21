<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<?php if ($canClose): ?>
<form method="post" action="/finance/cash-closings" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-4"><label class="form-label" for="account">Caisse</label><select class="form-select" id="account" name="account"><?php foreach ($cash as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name'] . ' — ' . $a['antenne_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="counted">Montant compté (FCFA)</label><input class="form-control" id="counted" name="counted" inputmode="numeric" required></div>
  <div class="col-md-5"><label class="form-label" for="note">Explication de l'écart (si écart)</label><input class="form-control" id="note" name="note" maxlength="255"></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Clôturer la caisse du jour</button> <span class="form-text">Le solde théorique n'est pas affiché avant le comptage.</span></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>Caisse</th><th class="text-end">Théorique</th><th class="text-end">Compté</th><th class="text-end">Écart</th><th>Explication</th><th>Par</th></tr></thead><tbody>
<?php foreach ($closings as $c): ?><tr><td><?= e(fr_day($c['closing_date'])) ?></td><td><?= e($c['account_name']) ?></td><td class="text-end"><?= e($M((int) $c['expected_balance'])) ?></td><td class="text-end"><?= e($M((int) $c['counted_amount'])) ?></td><td class="text-end"><?= (int) $c['difference'] === 0 ? '0' : '<strong>' . e($M((int) $c['difference'])) . '</strong>' ?></td><td><?= e($c['note'] ?? '') ?></td><td><?= e($c['closer']) ?></td></tr><?php endforeach; ?>
<?php if ($closings === []): ?><tr><td colspan="7" class="text-center text-muted">Aucune clôture.</td></tr><?php endif; ?>
</tbody></table></div>
