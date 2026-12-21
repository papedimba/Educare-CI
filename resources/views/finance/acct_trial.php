<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Balance générale — du <?= e(fr_day($from)) ?> au <?= e(fr_day($to)) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<form method="get" class="row g-2 align-items-end mb-3 no-print">
  <div class="col-md-3"><label class="form-label" for="from">Du</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="to">Au</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Afficher</button></div>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Compte</th><th class="text-end">Débit</th><th class="text-end">Crédit</th><th class="text-end">Solde</th></tr></thead><tbody>
<?php foreach ($t['rows'] as $r): ?><tr><td><?= e($r['code'] . ' ' . $r['label']) ?></td><td class="text-end"><?= e(\App\Core\Money::format($r['debit'])) ?></td><td class="text-end"><?= e(\App\Core\Money::format($r['credit'])) ?></td><td class="text-end"><?= e(\App\Core\Money::format($r['solde'])) ?></td></tr><?php endforeach; ?>
<?php if ($t['rows'] === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun mouvement.</td></tr><?php endif; ?>
</tbody><tfoot><tr><th>Total</th><th class="text-end"><?= e(\App\Core\Money::format($t['debit'])) ?></th><th class="text-end"><?= e(\App\Core\Money::format($t['credit'])) ?></th><th class="text-end"><?= $t['debit'] === $t['credit'] ? 'Équilibrée' : 'DÉSÉQUILIBRÉE' ?></th></tr></tfoot></table></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
