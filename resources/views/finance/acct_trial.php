<form method="get" class="row g-2 align-items-end mb-3">
  <div class="col-md-3"><label class="form-label" for="from">Du</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="to">Au</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Afficher</button></div>
</form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Compte</th><th class="text-end">Débit</th><th class="text-end">Crédit</th><th class="text-end">Solde</th></tr></thead><tbody>
<?php foreach ($t['rows'] as $r): ?><tr><td><?= e($r['code'] . ' ' . $r['label']) ?></td><td class="text-end"><?= e(\App\Core\Money::format($r['debit'])) ?></td><td class="text-end"><?= e(\App\Core\Money::format($r['credit'])) ?></td><td class="text-end"><?= e(\App\Core\Money::format($r['solde'])) ?></td></tr><?php endforeach; ?>
<?php if ($t['rows'] === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun mouvement.</td></tr><?php endif; ?>
</tbody><tfoot><tr><th>Total</th><th class="text-end"><?= e(\App\Core\Money::format($t['debit'])) ?></th><th class="text-end"><?= e(\App\Core\Money::format($t['credit'])) ?></th><th class="text-end"><?= $t['debit'] === $t['credit'] ? 'Équilibrée' : 'DÉSÉQUILIBRÉE' ?></th></tr></tfoot></table></div>
