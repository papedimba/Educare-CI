<?php /** @var App\Core\View $v */ ?>
<p class="text-muted small">Deux modes : <strong>forfait mensuel</strong> (une ligne par mois) ou <strong>jours de présence</strong> (nuits « présent » du mois, facturées une fois le mois écoulé). La génération crée des brouillons de facture, jamais émis automatiquement ; elle est sans doublon par admission et par mois.</p>
<div class="card mb-3 no-print"><div class="card-header">Générer les brouillons du mois</div><div class="card-body">
<form method="post" action="/finance/boarding/generate" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-5"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="period">Mois (AAAA-MM)</label><input class="form-control" id="period" name="period" value="<?= e($period) ?>" pattern="\d{4}-\d{2}" required></div>
  <div class="col-md-3 d-flex align-items-end"><button class="btn btn-ec w-100" type="submit">Générer</button></div>
</form></div></div>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Enfant</th><th>Antenne</th><th>Paramètres</th><th>Dernier mois facturé</th><th>Configurer</th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?>
    <tr><td><?= e($x['matricule'] . ' · ' . $x['last_name'] . ' ' . $x['first_name']) ?></td><td><?= e($x['antenne_name']) ?></td>
      <td><?= $x['mode'] === null ? '<span class="text-muted">Non configuré</span>' : e(($modes[$x['mode']] ?? $x['mode']) . ' · ' . $x['service_label'] . ' · ' . $x['payer_name'] . ($x['unit_price'] !== null ? ' · ' . $x['unit_price'] . ' FCFA' : ' · tarif du catalogue')) ?></td>
      <td><?= e((string) ($x['last_period'] ?? '—')) ?></td>
      <td><form method="post" action="/finance/boarding/configure" class="d-flex flex-wrap gap-1"><?= $v->csrfField() ?><input type="hidden" name="admission" value="<?= e($x['uuid']) ?>">
        <select class="form-select form-select-sm w-auto" name="mode" aria-label="Mode"><?php foreach ($modes as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
        <select class="form-select form-select-sm w-auto" name="service" aria-label="Service" required><option value="">Service…</option><?php foreach ($options['services'] as $s): ?><option value="<?= e($s['uuid']) ?>"><?= e($s['label']) ?></option><?php endforeach; ?></select>
        <select class="form-select form-select-sm w-auto" name="payer" aria-label="Payeur" required><option value="">Payeur…</option><?php foreach ($options['payers'] as $p): ?><option value="<?= e($p['uuid']) ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select>
        <input class="form-control form-control-sm w-auto" name="unit_price" placeholder="Prix (facultatif)" aria-label="Prix unitaire facultatif" size="10">
        <button class="btn btn-sm btn-outline-secondary" type="submit">Enregistrer</button></form></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune admission en cours.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="small text-muted">Prérequis : un service du catalogue de catégorie « Internat » et son tarif pour l'année scolaire (menu Catalogue).</p>
