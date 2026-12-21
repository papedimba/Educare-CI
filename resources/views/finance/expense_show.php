<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<h2 class="h5"><?= e($e['description']) ?> — <?= e($statuses[$e['status']] ?? $e['status']) ?></h2>
<dl class="row"><dt class="col-sm-3">Fournisseur</dt><dd class="col-sm-9"><?= e($e['supplier_name']) ?> · <?= e($e['antenne_name']) ?></dd>
<dt class="col-sm-3">Catégorie</dt><dd class="col-sm-9"><?= e($categories[$e['category']][0] ?? $e['category']) ?> · pièce <?= e($e['reference'] ?? '—') ?> · <?= e(fr_day($e['expense_date'])) ?></dd>
<dt class="col-sm-3">Montant</dt><dd class="col-sm-9"><?= e($M((int) $e['amount'])) ?> · payé <?= e($M((int) $e['paid_total'])) ?> · reste <?= e($M((int) $e['balance'])) ?></dd>
<dt class="col-sm-3">Saisie par</dt><dd class="col-sm-9"><?= e($e['requester']) ?></dd>
<?php if ($e['refusal_reason']): ?><dt class="col-sm-3">Motif du refus</dt><dd class="col-sm-9"><?= e($e['refusal_reason']) ?></dd><?php endif; ?></dl>
<?php if ($canDecide): ?>
<div class="d-flex gap-2 mb-3"><form method="post" action="/finance/expenses/<?= e($e['uuid']) ?>/approve" data-confirm="Approuver et comptabiliser cette dépense ?"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Approuver</button></form>
<form method="post" action="/finance/expenses/<?= e($e['uuid']) ?>/refuse" class="d-flex gap-2"><?= $v->csrfField() ?><input class="form-control" name="reason" maxlength="255" placeholder="Motif du refus" required><button class="btn btn-outline-danger" type="submit">Refuser</button></form></div>
<?php endif; ?>
<?php if ($canPay && $e['status'] === 'APPROUVEE'): ?>
<form method="post" action="/finance/expenses/<?= e($e['uuid']) ?>/pay" class="row g-2 align-items-end mb-3"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="col-md-5"><label class="form-label" for="account">Compte</label><select class="form-select" id="account" name="account"><?php foreach ($e['accounts'] as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name'] . ' — ' . $M((int) $a['balance'])) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="amount">Montant (FCFA)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" value="<?= (int) $e['balance'] ?>" required></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Décaisser</button></div></form>
<?php endif; ?>
<?php if ($e['payments']): ?><h3 class="h6">Décaissements</h3><ul><?php foreach ($e['payments'] as $p): ?><li><?= e($M((int) $p['amount'])) ?> — <?= e($p['account_name']) ?> — <?= e($p['paid_at']) ?></li><?php endforeach; ?></ul><?php endif; ?>
