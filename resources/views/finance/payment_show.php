<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Reçu de paiement</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<h2 class="h5"><?= e($p['receipt_no'] ?? 'Paiement non confirmé') ?> — <?= e($p['status']) ?></h2>
<dl class="row"><dt class="col-sm-3">Payeur</dt><dd class="col-sm-9"><?= e($p['payer_name']) ?></dd><dt class="col-sm-3">Mode</dt><dd class="col-sm-9"><?= e($methods[$p['method']] ?? $p['method']) ?> · <?= e($p['account_name']) ?></dd>
<dt class="col-sm-3">Montant</dt><dd class="col-sm-9"><?= e($M((int) $p['amount'])) ?> · affecté <?= e($M((int) $p['allocated_total'])) ?> · remboursé <?= e($M((int) $p['refunded_total'])) ?> · disponible <?= e($M(max(0, (int) $p['free']))) ?></dd>
<?php if ($p['provider_ref']): ?><dt class="col-sm-3">Référence</dt><dd class="col-sm-9"><?= e($p['provider_ref']) ?></dd><?php endif; ?>
<?php if ($p['confirmation_source']): ?><dt class="col-sm-3">Confirmé par</dt><dd class="col-sm-9"><?= e($p['confirmation_source']) ?></dd><?php endif; ?></dl>
<?php if ($p['status'] === 'EN_ATTENTE' && $canReceive): ?>
<div class="d-flex gap-2 mb-3 no-print"><form method="post" action="/finance/payments/<?= e($p['uuid']) ?>/confirm"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit"><?= in_array($p['method'], ['MOBILE_MONEY', 'EN_LIGNE'], true) ? 'Vérifier auprès du prestataire' : 'Confirmer l\'encaissement' ?></button></form>
<form method="post" action="/finance/payments/<?= e($p['uuid']) ?>/cancel" data-confirm="Annuler ce paiement en attente ?"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Annuler</button></form></div>
<?php endif; ?>
<?php if ($p['status'] === 'CONFIRME' && $canReceive && $p['free'] > 0 && $p['open_invoices']): ?>
<form method="post" action="/finance/payments/<?= e($p['uuid']) ?>/allocate" class="row g-2 align-items-end mb-3 no-print"><?= $v->csrfField() ?>
  <div class="col-md-5"><label class="form-label" for="invoice">Facture</label><select class="form-select" id="invoice" name="invoice"><?php foreach ($p['open_invoices'] as $i): ?><option value="<?= e($i['uuid']) ?>"><?= e($i['number'] . ' — reste ' . $M((int) $i['balance'])) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="amount">Montant (FCFA)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Affecter</button></div></form>
<?php endif; ?>
<?php if ($p['allocations']): ?><h3 class="h6">Affectations</h3><ul><?php foreach ($p['allocations'] as $a): ?><li><a href="/finance/invoices/<?= e($a['invoice_uuid']) ?>"><?= e($a['number']) ?></a> — <?= e($M((int) $a['amount'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($p['refunds']): ?><h3 class="h6">Remboursements</h3><ul><?php foreach ($p['refunds'] as $a): ?><li><?= e($M((int) $a['amount'])) ?> — <?= e($a['status']) ?> — <?= e($a['reason']) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($p['status'] === 'CONFIRME' && $canRefund && $p['free'] > 0): ?>
<form method="post" action="/finance/payments/<?= e($p['uuid']) ?>/refunds" class="row g-2 align-items-end no-print"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="col-md-3"><label class="form-label" for="r_amount">Remboursement (FCFA)</label><input class="form-control" id="r_amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-6"><label class="form-label" for="r_reason">Motif</label><input class="form-control" id="r_reason" name="reason" maxlength="255" required></div>
  <div class="col-md-3"><button class="btn btn-outline-danger" type="submit">Demander (validation d'un second responsable)</button></div></form>
<?php endif; ?>
<div class="print-only print-signatures"><div>Le caissier<br>(signature et cachet)</div><div>Le payeur<br>(signature)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?></p>
