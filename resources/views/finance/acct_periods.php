<?php if (!$validated): ?><div class="alert alert-warning">Référentiel comptable non validé : la clôture d'une période est refusée tant qu'un expert-comptable n'a pas validé le plan comptable.</div><?php endif; ?>
<?php if ($canManage): ?>
<form method="post" action="/finance/accounting/years" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="year">Ouvrir l'exercice</label><input class="form-control" id="year" name="year" inputmode="numeric" maxlength="4" value="<?= e(gmdate('Y')) ?>" required></div>
  <div class="col-md-2"><button class="btn btn-ec" type="submit">Ouvrir</button></div></form>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Exercice</th><th>Période</th><th>État</th><th></th></tr></thead><tbody>
<?php foreach ($periods as $p): ?><tr><td><?= e($p['fy']) ?></td><td><?= e(substr($p['start_date'], 0, 7)) ?></td><td><?= e($p['status']) ?></td>
<td class="text-end"><?php if ($canClose && $p['status'] === 'OUVERTE'): ?><form method="post" action="/finance/accounting/periods/<?= e(substr($p['start_date'], 0, 7)) ?>/close" class="d-inline" data-confirm="Clôturer cette période ? Plus aucune écriture ne pourra y être passée."><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Clôturer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if ($periods === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun exercice ouvert.</td></tr><?php endif; ?>
</tbody></table></div>
