<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<?php if ($v->can('treasury.transfer')): ?>
<form method="post" action="/finance/transfers" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="col-md-3"><label class="form-label" for="from">De</label><select class="form-select" id="from" name="from"><?php foreach ($accounts as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name'] . ' — ' . $a['antenne_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="to">Vers</label><select class="form-select" id="to" name="to"><?php foreach ($accounts as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name'] . ' — ' . $a['antenne_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="amount">Montant (FCFA)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-4"><label class="form-label" for="reason">Motif</label><input class="form-control" id="reason" name="reason" maxlength="255" required></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Transférer</button> <span class="form-text">Même antenne uniquement ; solde source suffisant.</span></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table"><thead><tr><th>Date</th><th>De</th><th>Vers</th><th>Motif</th><th class="text-end">Montant</th></tr></thead><tbody>
<?php foreach ($transfers as $t): ?><tr><td><?= e(fr_dt($t['created_at'])) ?></td><td><?= e($t['from_name']) ?></td><td><?= e($t['to_name']) ?></td><td><?= e($t['reason']) ?></td><td class="text-end"><?= e($M((int) $t['amount'])) ?></td></tr><?php endforeach; ?>
<?php if ($transfers === []): ?><tr><td colspan="5" class="text-center text-muted">Aucun transfert.</td></tr><?php endif; ?>
</tbody></table></div>
