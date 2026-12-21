<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Rapports financiers — du <?= e(fr_day($from)) ?> au <?= e(fr_day($to)) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<form method="get" class="row g-2 align-items-end mb-3 no-print">
  <div class="col-md-3"><label class="form-label" for="from">Du</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="to">Au</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Afficher</button></div>
</form>
<h2 class="h5">Impayés par ancienneté <a class="btn btn-sm btn-outline-secondary ms-2 no-print" href="/finance/reports/export/impayes">CSV</a></h2>
<div class="table-responsive mb-4"><table class="table table-sm align-middle"><thead><tr><th>Payeur</th><th>Antenne</th><?php foreach ($buckets as $b): ?><th class="text-end"><?= e($b) ?></th><?php endforeach; ?><th class="text-end">Total</th></tr></thead><tbody>
<?php foreach ($aged as $a): ?><tr><td><?= e($a['payer']) ?></td><td><?= e($a['antenne']) ?></td><?php foreach ($a['b'] as $x): ?><td class="text-end"><?= $x ? e($M($x)) : '' ?></td><?php endforeach; ?><td class="text-end"><strong><?= e($M($a['total'])) ?></strong></td></tr><?php endforeach; ?>
<?php if ($aged === []): ?><tr><td colspan="8" class="text-center text-muted">Aucun impayé.</td></tr><?php endif; ?>
</tbody></table></div>
<h2 class="h5">Encaissements confirmés <a class="btn btn-sm btn-outline-secondary ms-2 no-print" href="/finance/reports/export/encaissements?from=<?= e($from) ?>&amp;to=<?= e($to) ?>">CSV</a></h2>
<div class="table-responsive mb-4"><table class="table table-sm"><thead><tr><th>Mode</th><th class="text-end">Nombre</th><th class="text-end">Total</th></tr></thead><tbody>
<?php foreach ($collections as $c): ?><tr><td><?= e($methods[$c['method']] ?? $c['method']) ?></td><td class="text-end"><?= (int) $c['n'] ?></td><td class="text-end"><?= e($M((int) $c['total'])) ?></td></tr><?php endforeach; ?>
<?php if ($collections === []): ?><tr><td colspan="3" class="text-center text-muted">Aucun encaissement sur la période.</td></tr><?php endif; ?>
</tbody></table></div>
<h2 class="h5">Dépenses approuvées <a class="btn btn-sm btn-outline-secondary ms-2 no-print" href="/finance/reports/export/depenses?from=<?= e($from) ?>&amp;to=<?= e($to) ?>">CSV</a></h2>
<div class="table-responsive mb-4"><table class="table table-sm"><thead><tr><th>Catégorie</th><th class="text-end">Nombre</th><th class="text-end">Total</th><th class="text-end">Payé</th></tr></thead><tbody>
<?php foreach ($expenses as $x): ?><tr><td><?= e(\App\Services\ExpenseService::CATEGORIES[$x['category']][0] ?? $x['category']) ?></td><td class="text-end"><?= (int) $x['n'] ?></td><td class="text-end"><?= e($M((int) $x['total'])) ?></td><td class="text-end"><?= e($M((int) $x['paid'])) ?></td></tr><?php endforeach; ?>
<?php if ($expenses === []): ?><tr><td colspan="4" class="text-center text-muted">Aucune dépense sur la période.</td></tr><?php endif; ?>
</tbody></table></div>
<h2 class="h5">Position de trésorerie</h2>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Compte</th><th>Antenne</th><th class="text-end">Solde</th></tr></thead><tbody>
<?php foreach ($treasury as $t): ?><tr><td><?= e($t['name']) ?></td><td><?= e($t['antenne']) ?></td><td class="text-end"><?= e($M((int) $t['balance'])) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
