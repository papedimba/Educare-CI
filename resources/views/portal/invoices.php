<h2 class="h6">Factures</h2>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>N°</th><th>Date</th><th>Échéance</th><th class="text-end">Total</th><th class="text-end">Reste dû</th></tr></thead><tbody>
<?php foreach ($invoices as $i): $due = (int) $i['total'] - (int) $i['paid_total'] - (int) $i['credited_total']; ?>
<tr><td><?= e($i['number']) ?><?= $i['kind'] === 'AVOIR' ? ' (avoir)' : '' ?></td><td><?= e(fr_day($i['issue_date']) ? date('d/m/Y', strtotime(fr_day($i['issue_date']))) : '') ?></td><td><?= e(fr_day($i['due_date']) ? date('d/m/Y', strtotime(fr_day($i['due_date']))) : '') ?></td>
<td class="text-end"><?= e(App\Core\Money::format((int) $i['total'])) ?></td><td class="text-end"><?= e(App\Core\Money::format(max(0, $due))) ?></td></tr>
<?php endforeach; ?>
<?php if ($invoices === []): ?><tr><td colspan="5" class="text-muted">Aucune facture.</td></tr><?php endif; ?>
</tbody></table></div>
<h2 class="h6 mt-4">Reçus</h2>
<table class="table table-sm"><thead><tr><th>Reçu</th><th>Date</th><th class="text-end">Montant</th></tr></thead><tbody>
<?php foreach ($receipts as $p): ?>
<tr><td><?= e($p['receipt_no']) ?></td><td><?= e(fr_dt($p['received_at'])) ?></td><td class="text-end"><?= e(App\Core\Money::format((int) $p['amount'])) ?></td></tr>
<?php endforeach; ?>
<?php if ($receipts === []): ?><tr><td colspan="3" class="text-muted">Aucun reçu.</td></tr><?php endif; ?>
</tbody></table>
<div class="alert alert-info small">Le paiement en ligne n'est pas encore disponible. Réglez auprès de l'établissement (espèces, virement ou Mobile Money selon les modalités communiquées) ; votre reçu apparaîtra ici après encaissement confirmé.</div>
