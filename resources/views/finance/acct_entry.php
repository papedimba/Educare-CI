<h2 class="h5">Écriture <?= e($e['journal']) ?> n°<?= (int) $e['entry_no'] ?> du <?= e(fr_day($e['entry_date'])) ?></h2>
<p><?= e($e['label']) ?> <span class="badge text-bg-secondary">Validée — immuable</span></p>
<div class="table-responsive mb-3"><table class="table"><thead><tr><th>Compte</th><th>Libellé</th><th class="text-end">Débit</th><th class="text-end">Crédit</th></tr></thead><tbody>
<?php foreach ($e['lines'] as $l): ?><tr><td><?= e($l['code']) ?> <?= e($l['account_label']) ?></td><td><?= e($l['label'] ?? '') ?></td><td class="text-end"><?= (int) $l['debit'] > 0 ? e(\App\Core\Money::format((int) $l['debit'])) : '' ?></td><td class="text-end"><?= (int) $l['credit'] > 0 ? e(\App\Core\Money::format((int) $l['credit'])) : '' ?></td></tr><?php endforeach; ?>
</tbody><tfoot><tr><th colspan="2">Total</th><th class="text-end"><?= e(\App\Core\Money::format((int) $e['total_debit'])) ?></th><th class="text-end"><?= e(\App\Core\Money::format((int) $e['total_credit'])) ?></th></tr></tfoot></table></div>
<?php if ($e['reversed_by']): ?><p>Contrepassée par <a href="/finance/accounting/entries/<?= e($e['reversed_by']) ?>">cette écriture</a>.</p><?php endif; ?>
<?php if ($canReverse && $e['source_type'] === 'MANUAL' && !$e['reversed_by']): ?>
<form method="post" action="/finance/accounting/entries/<?= e($e['uuid']) ?>/reverse" class="row g-2 align-items-end" data-confirm="Contrepasser cette écriture ?"><?= $v->csrfField() ?>
  <div class="col-md-8"><label class="form-label" for="reason">Motif de contrepassation</label><input class="form-control" id="reason" name="reason" maxlength="150" required></div>
  <div class="col-md-4"><button class="btn btn-outline-danger" type="submit">Contrepasser</button></div></form>
<?php elseif ($e['source_type'] !== 'MANUAL' && $e['source_type'] !== 'REVERSAL'): ?><p class="form-text">Écriture automatique : corrigez-la par un avoir (facture) ou un remboursement (encaissement).</p><?php endif; ?>
