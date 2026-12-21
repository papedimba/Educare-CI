<?php $M = static fn (int $n): string => \App\Core\Money::format($n); ?>
<?php if (!$services && $v->can('subscriptions.view') && !$v->can('billing.view')): ?><div class="alert alert-info">Aucun service de votre catégorie n'existe au catalogue : demandez au comptable de l'ajouter (catégorie Transport ou Restauration).</div><?php endif; ?>
<?php if ($services && $sel): ?>
<form method="get" class="row g-2 align-items-end mb-3"><div class="col-md-4"><label class="form-label" for="antenne_sel">Antenne</label><select class="form-select" id="antenne_sel" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $a['uuid'] === $sel['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div><div class="col-md-2"><button class="btn btn-outline-secondary" type="submit">Changer</button></div></form>
<form method="post" action="/operations/subscriptions" class="row g-2 align-items-end mb-4"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="service">Service</label><select class="form-select" id="service" name="service"><?php foreach ($services as $s): ?><option value="<?= e($s['uuid']) ?>"><?= e($s['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="child">Enfant</label><select class="form-select" id="child" name="child" required><?php foreach ($children as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' — ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="payer">Payeur</label><select class="form-select" id="payer" name="payer" required><?php foreach ($payers as $p): ?><option value="<?= e($p['uuid']) ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="start_date">Début</label><input class="form-control" type="date" id="start_date" name="start_date" value="<?= e(gmdate('Y-m-d')) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="unit_price">Prix mensuel (vide = tarif)</label><input class="form-control" id="unit_price" name="unit_price" inputmode="numeric"></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Abonner</button></div>
</form>
<?php endif; ?>
<?php if ($canBill && $sel): ?>
<form method="post" action="/operations/subscriptions/generate" class="row g-2 align-items-end mb-4" data-confirm="Générer les brouillons de facture du mois ?"><?= $v->csrfField() ?>
  <input type="hidden" name="antenne" value="<?= e($sel['uuid']) ?>">
  <div class="col-md-3"><label class="form-label" for="period">Facturer le mois</label><input class="form-control" id="period" name="period" value="<?= e(gmdate('Y-m')) ?>" pattern="\d{4}-\d{2}" required></div>
  <div class="col-md-5"><button class="btn btn-outline-secondary" type="submit">Générer les brouillons (une seule fois par abonnement et par mois)</button></div>
</form>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Enfant</th><th>Service</th><th>Payeur</th><th>Début</th><th>Fin</th><th>État</th><th></th></tr></thead><tbody>
<?php foreach ($subs as $s): ?><tr><td><?= e($s['matricule'] . ' — ' . $s['last_name'] . ' ' . $s['first_name']) ?></td><td><?= e($s['service_label']) ?></td><td><?= e($s['payer_name']) ?></td><td><?= e(fr_day($s['start_date'])) ?></td><td><?= e(fr_day($s['end_date']) ?? '') ?></td><td><?= e($s['status']) ?></td>
<td class="text-end"><?php if ($s['status'] === 'ACTIF' && $services): ?><form method="post" action="/operations/subscriptions/<?= e($s['uuid']) ?>/end" class="d-flex gap-1" data-confirm="Terminer cet abonnement ?"><?= $v->csrfField() ?><input class="form-control form-control-sm" type="date" name="end_date" value="<?= e(gmdate('Y-m-d')) ?>" aria-label="Date de fin"><button class="btn btn-sm btn-outline-danger" type="submit">Terminer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if ($subs === []): ?><tr><td colspan="7" class="text-center text-muted">Aucun abonnement.</td></tr><?php endif; ?>
</tbody></table></div>
