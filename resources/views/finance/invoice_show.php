<?php $M = static fn (int $n): string => \App\Core\Money::format($n); $draft = $i['status'] === 'BROUILLON'; ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br><?= e($i['antenne_name']) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="mb-3"><h2 class="h5 mb-1"><?= e($i['number'] ?? 'Brouillon') ?> — <?= e($i['kind'] === 'AVOIR' ? 'Avoir' : 'Facture') ?> (<?= e($i['status']) ?>)</h2>
<div class="text-muted">Payeur : <?= e($i['payer_name']) ?> · Antenne : <?= e($i['antenne_name']) ?><?= $i['due_date'] ? ' · Échéance ' . e(fr_day($i['due_date'])) : '' ?></div></div>
<div class="table-responsive mb-3"><table class="table align-middle"><thead><tr><th>#</th><th>Désignation</th><th>Enfant</th><th class="text-end">Qté</th><th class="text-end">PU</th><th class="text-end">Remise</th><th class="text-end">Total</th><th></th></tr></thead><tbody>
<?php foreach ($i['lines'] as $l): ?><tr><td><?= (int) $l['line_no'] ?></td><td><?= e($l['description']) ?></td><td><?= e($l['matricule'] ?? '') ?></td><td class="text-end"><?= (int) $l['qty'] ?></td><td class="text-end"><?= e($M((int) $l['unit_price'])) ?></td><td class="text-end"><?= e($M((int) $l['discount'])) ?></td><td class="text-end"><?= e($M((int) $l['line_total'])) ?></td>
<td class="text-end"><?php if ($draft && $canManage): ?><form method="post" action="/finance/invoices/<?= e($i['uuid']) ?>/lines/<?= (int) $l['line_no'] ?>/remove" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if ($i['lines'] === []): ?><tr><td colspan="8" class="text-center text-muted">Aucune ligne.</td></tr><?php endif; ?>
</tbody><tfoot><tr><th colspan="6" class="text-end">Total</th><th class="text-end"><?= e($M((int) $i['total'])) ?></th><th></th></tr>
<?php if ($i['status'] === 'EMISE' && $i['kind'] === 'FACTURE'): ?><tr><td colspan="6" class="text-end">Payé</td><td class="text-end"><?= e($M((int) $i['paid_total'])) ?></td><td></td></tr><tr><td colspan="6" class="text-end">Avoirs</td><td class="text-end"><?= e($M((int) $i['credited_total'])) ?></td><td></td></tr><tr><th colspan="6" class="text-end">Reste dû</th><th class="text-end"><?= e($M((int) $i['balance'])) ?></th><td></td></tr><?php endif; ?></tfoot></table></div>
<?php if ($draft && $canManage): ?>
<form method="post" action="/finance/invoices/<?= e($i['uuid']) ?>/lines" class="row g-2 align-items-end mb-3 no-print"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="service">Service</label><select class="form-select" id="service" name="service"><?php foreach ($services as $s): ?><option value="<?= e($s['uuid']) ?>"><?= e($s['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="child">Enfant (facultatif)</label><select class="form-select" id="child" name="child"><option value="">—</option><?php foreach ($children as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' — ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-1"><label class="form-label" for="qty">Qté</label><input class="form-control" id="qty" name="qty" value="1" inputmode="numeric"></div>
  <div class="col-md-2"><label class="form-label" for="unit_price">PU (vide = tarif)</label><input class="form-control" id="unit_price" name="unit_price" inputmode="numeric"></div>
  <div class="col-md-1"><label class="form-label" for="discount">Remise</label><input class="form-control" id="discount" name="discount" inputmode="numeric"></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Ajouter</button></div>
</form>
<div class="d-flex gap-2 no-print"><form method="post" action="/finance/invoices/<?= e($i['uuid']) ?>/issue" data-confirm="Émettre la facture ? Elle sera numérotée et comptabilisée, puis ne sera plus modifiable."><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Émettre</button></form>
<form method="post" action="/finance/invoices/<?= e($i['uuid']) ?>/cancel" data-confirm="Annuler ce brouillon ?"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Annuler le brouillon</button></form></div>
<?php endif; ?>
<?php if ($i['status'] === 'EMISE' && $i['kind'] === 'FACTURE'): ?>
<?php if ($i['entry_uuid'] && $v->can('acct.view')): ?><p class="mt-3 no-print"><a href="/finance/accounting/entries/<?= e($i['entry_uuid']) ?>">Voir l'écriture comptable</a></p><?php endif; ?>
<?php if ($i['allocations']): ?><h3 class="h6 mt-3">Paiements affectés</h3><ul><?php foreach ($i['allocations'] as $a): ?><li><a href="/finance/payments/<?= e($a['payment_uuid']) ?>"><?= e($a['receipt_no']) ?></a> — <?= e($M((int) $a['amount'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($i['credit_notes']): ?><h3 class="h6 mt-3">Avoirs</h3><ul><?php foreach ($i['credit_notes'] as $a): ?><li><a href="/finance/invoices/<?= e($a['uuid']) ?>"><?= e($a['number']) ?></a> — <?= e($M((int) $a['total'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($canCredit && $i['balance'] > 0): ?>
<form method="post" action="/finance/invoices/<?= e($i['uuid']) ?>/credit" class="row g-2 align-items-end mt-2 no-print" data-confirm="Émettre cet avoir ?"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="col-md-3"><label class="form-label" for="c_service">Service</label><select class="form-select" id="c_service" name="service"><?php foreach ($i['lines'] as $l): ?><option value="<?= e($l['service_uuid'] ?? '') ?>"><?= e($l['service_label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="c_amount">Montant (FCFA)</label><input class="form-control" id="c_amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-5"><label class="form-label" for="c_reason">Motif</label><input class="form-control" id="c_reason" name="reason" maxlength="255" required></div>
  <div class="col-md-2"><button class="btn btn-outline-danger" type="submit">Émettre l'avoir</button></div>
</form><?php endif; ?>
<?php endif; ?>
<?php if ($i['kind'] === 'AVOIR' && !empty($i['credit_for_invoice_id'])): ?><p class="text-muted">Avoir : il réduit le reste dû de la facture d'origine.</p><?php endif; ?>
<div class="print-only print-signatures"><div>Le caissier / La comptabilité<br>(signature et cachet)</div><div>Le client<br>(lu et approuvé)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?></p>
