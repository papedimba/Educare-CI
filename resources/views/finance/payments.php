<?php $M = static fn (int $n): string => \App\Core\Money::format($n); $st = ['' => 'Tous', 'EN_ATTENTE' => 'En attente', 'CONFIRME' => 'Confirmés', 'ECHOUE' => 'Échoués', 'ANNULE' => 'Annulés']; ?>
<?php if ($v->can('payments.receive')): ?>
<form method="post" action="/finance/payments" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?><input type="hidden" name="idempotency_key" value="<?= e(bin2hex(random_bytes(16))) ?>">
  <div class="col-md-3"><label class="form-label" for="payer">Payeur</label><select class="form-select" id="payer" name="payer" required><?php foreach ($payers as $p): ?><option value="<?= e($p['uuid']) ?>"><?= e($p['name'] . ' (' . $p['antenne_name'] . ')') ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="method">Mode</label><select class="form-select" id="method" name="method"><?php foreach ($methods as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="account">Compte</label><select class="form-select" id="account" name="account" required><?php foreach ($accounts as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name'] . ' — ' . $a['antenne_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="amount">Montant (FCFA)</label><input class="form-control" id="amount" name="amount" inputmode="numeric" required></div>
  <div class="col-md-2"><label class="form-label" for="provider_ref">Réf. transaction</label><input class="form-control" id="provider_ref" name="provider_ref" maxlength="80"></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Enregistrer l'encaissement</button> <span class="form-text">Espèces : encaissées immédiatement. Mobile Money / en ligne : restent EN ATTENTE jusqu'à confirmation du prestataire.</span></div>
</form>
<?php endif; ?>
<?php if ($refunds): ?><h2 class="h5">Remboursements à valider</h2>
<div class="table-responsive mb-4"><table class="table align-middle"><thead><tr><th>Paiement</th><th>Payeur</th><th>Demandeur</th><th>Motif</th><th class="text-end">Montant</th><th></th></tr></thead><tbody>
<?php foreach ($refunds as $r): ?><tr><td><a href="/finance/payments/<?= e($r['payment_uuid']) ?>"><?= e($r['receipt_no']) ?></a></td><td><?= e($r['payer_name']) ?></td><td><?= e($r['requester']) ?></td><td><?= e($r['reason']) ?></td><td class="text-end"><?= e($M((int) $r['amount'])) ?></td>
<td class="text-end"><form method="post" action="/finance/refunds/<?= e($r['uuid']) ?>/approve" class="d-inline" data-confirm="Verser ce remboursement ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-ec" type="submit">Approuver</button></form>
<form method="post" action="/finance/refunds/<?= e($r['uuid']) ?>/refuse" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Refuser</button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<form method="get" class="mb-3"><label class="form-label" for="status">État</label> <select class="form-select d-inline w-auto" id="status" name="status"><?php foreach ($st as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select> <button class="btn btn-outline-secondary" type="submit">Filtrer</button></form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Reçu</th><th>Payeur</th><th>Mode</th><th>État</th><th class="text-end">Montant</th><th></th></tr></thead><tbody>
<?php foreach ($payments as $p): ?><tr><td><?= e($p['receipt_no'] ?? '—') ?></td><td><?= e($p['payer_name']) ?></td><td><?= e($methods[$p['method']] ?? $p['method']) ?></td><td><?= e($p['status']) ?></td><td class="text-end"><?= e($M((int) $p['amount'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/finance/payments/<?= e($p['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
<?php if ($payments === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun paiement.</td></tr><?php endif; ?>
</tbody></table></div>
