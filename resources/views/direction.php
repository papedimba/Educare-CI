<?php $m = static fn (int $v): string => App\Core\Money::format($v); ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <?php foreach (['week' => 'Semaine', 'month' => 'Mois', 'quarter' => 'Trimestre', 'year' => 'Année'] as $k => $l): ?><a class="btn btn-sm btn-<?= $preset === $k ? 'primary' : 'outline-secondary' ?>" href="/direction?preset=<?= e($k) ?>&amp;ref=<?= e($ref) ?>"><?= e($l) ?></a><?php endforeach; ?>
  <form method="get" class="d-flex gap-1 m-0"><input type="hidden" name="preset" value="<?= e($preset) ?>"><input class="form-control form-control-sm" type="date" name="ref" value="<?= e($ref) ?>" aria-label="Date de référence"><button class="btn btn-sm btn-outline-secondary" type="submit">Aller</button></form>
</div>
<p class="text-muted">Période : du <?= e(date('d/m/Y', strtotime($from))) ?> au <?= e(date('d/m/Y', strtotime($to))) ?> — périmètre de vos antennes.</p>
<?php
$cards = [
  'Enfants' => [['Inscrits', $d['children']['inscrits']], ['Accompagnés (équipe de suivi)', $d['children']['suivis']], ['Nouveaux dossiers', $d['children']['nouveaux']], ['Admissions', $d['children']['admissions']]],
  'Séances' => [['Programmées', $d['sessions']['programmees']], ['Réalisées', $d['sessions']['REALISEE']], ['Annulées', $d['sessions']['ANNULEE']]],
  'Comptes rendus' => [['Produits', $d['records']['produits']], ['En attente de validation', $d['records']['en_attente']], ['Validés', $d['records']['valides']], ['Publiés aux parents', $d['records']['publies']]],
  'Familles' => [['Réponses des parents', $d['parents']['reponses']], ['Lectures confirmées', $d['parents']['consultes']], ['Comptes parents actifs', $d['parents']['comptes_actifs']]],
  'Internat' => [['Enfants admis', $d['boarding']['en_cours']], ['Nuits présentes (période)', $d['boarding']['nuits']], ['Incidents (période)', $d['boarding']['incidents']]],
  'Interventions scolaires' => [['Missions (période)', $d['interventions']['missions']], ['Rapports à relire', $d['interventions']['en_attente']], ['dont en attente depuis plus de 7 jours', $d['interventions']['en_retard']], ['Rapports validés (période)', $d['interventions']['valides']], ['Établissements partenaires actifs', $d['interventions']['partenaires']]],
  'Personnel' => [['Effectif actif', $d['staff']['effectif']], ['Spécialistes actifs', $d['staff']['specialistes']]],
];
?>
<div class="row g-3 mb-3">
<?php foreach ($cards as $title => $items): ?>
  <div class="col-md-6 col-lg-4"><div class="card h-100"><div class="card-body"><h2 class="h6"><?= e($title) ?></h2>
    <?php foreach ($items as [$label, $val]): ?><div class="d-flex justify-content-between"><span><?= e($label) ?></span><strong><?= (int) $val ?></strong></div><?php endforeach; ?></div></div></div>
<?php endforeach; ?>
<?php if (isset($d['finance'])): ?>
  <div class="col-md-6 col-lg-4"><div class="card h-100"><div class="card-body"><h2 class="h6">Finances</h2>
    <div class="d-flex justify-content-between"><span>Facturé</span><strong><?= e($m($d['finance']['factures'])) ?></strong></div>
    <div class="d-flex justify-content-between"><span>Encaissé</span><strong><?= e($m($d['finance']['encaisse'])) ?></strong></div>
    <div class="d-flex justify-content-between"><span>Impayés échus</span><strong><?= e($m($d['finance']['impayes'])) ?></strong></div></div></div></div>
<?php endif; ?>
</div>
<div class="alert alert-light border small">Départements non encore informatisés : formation AESH, loisirs, coaching parental. Ils apparaîtront ici à l'installation de leurs modules.</div>
