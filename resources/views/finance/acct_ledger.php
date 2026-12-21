<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Grand livre — du <?= e(fr_day($from)) ?> au <?= e(fr_day($to)) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<form method="get" class="row g-2 align-items-end mb-3 no-print">
  <div class="col-md-4"><label class="form-label" for="account">Compte</label><select class="form-select" id="account" name="account"><?php foreach ($accounts as $a): ?><option value="<?= e($a['code']) ?>"<?= $code === $a['code'] ? ' selected' : '' ?>><?= e($a['code'] . ' ' . $a['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="from">Du</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="to">Au</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Afficher</button></div>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date</th><th>Journal</th><th>Libellé</th><th class="text-end">Débit</th><th class="text-end">Crédit</th><th class="text-end">Solde</th></tr></thead><tbody>
<?php foreach ($l['rows'] as $r): ?><tr><td><?= e(fr_day($r['entry_date'])) ?></td><td><?= e($r['journal']) ?></td><td><a href="/finance/accounting/entries/<?= e($r['uuid']) ?>"><?= e($r['label']) ?></a></td><td class="text-end"><?= (int) $r['debit'] ? e(\App\Core\Money::format((int) $r['debit'])) : '' ?></td><td class="text-end"><?= (int) $r['credit'] ? e(\App\Core\Money::format((int) $r['credit'])) : '' ?></td><td class="text-end"><?= e(\App\Core\Money::format((int) $r['balance'])) ?></td></tr><?php endforeach; ?>
<?php if ($l['rows'] === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun mouvement.</td></tr><?php endif; ?>
</tbody><tfoot><tr><th colspan="3">Totaux</th><th class="text-end"><?= e(\App\Core\Money::format($l['debit'])) ?></th><th class="text-end"><?= e(\App\Core\Money::format($l['credit'])) ?></th><th></th></tr></tfoot></table></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
