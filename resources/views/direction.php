<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Tableau de direction</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<?php
/** @var App\Core\View $v */
$m = static fn (int $x): string => App\Core\Money::format($x);
$monthNames = [1 => 'janv.', 2 => 'févr.', 3 => 'mars', 4 => 'avr.', 5 => 'mai', 6 => 'juin', 7 => 'juil.', 8 => 'août', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'déc.'];
$labels = array_map(static fn (array $t): string => $monthNames[(int) substr($t['month'], 5, 2)], $d['trend']);
$spLabels = App\Services\TherapyService::SPECIALTIES;
$palette = ['green', 'orange', 'blue', 'purple', 'teal', 'grey'];
$spParts = [];
$i = 0;
foreach ($d['specialties'] as $code => $n) { $spParts[] = ['label' => $spLabels[$code] ?? $code, 'value' => $n, 'class' => $palette[$i % count($palette)]]; $i++; }
$planned = max(0, $d['sessions']['programmees']);
$rate = $planned > 0 ? (int) round(100 * $d['sessions']['REALISEE'] / $planned) : null;
$rec = $d['records'];
$funnel = [['Produits', $rec['produits'], 'blue'], ['Validés', $rec['valides'], 'green'], ['Publiés aux parents', $rec['publies'], 'orange']];
$funnelMax = max(1, ...array_column($funnel, 1));
$kpis = [
    ['Enfants inscrits', $d['children']['inscrits'], 'users', 'tone-green'],
    ['Accompagnés (équipe de suivi)', $d['children']['suivis'], 'heart', 'tone-blue'],
    ['Séances réalisées', $d['sessions']['REALISEE'], 'activity', 'tone-orange'],
    ['Comptes rendus en attente', $rec['en_attente'], 'clipboard', 'tone-purple'],
];
?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <?php foreach (['week' => 'Semaine', 'month' => 'Mois', 'quarter' => 'Trimestre', 'year' => 'Année'] as $k => $l): ?><a class="btn btn-sm btn-<?= $preset === $k ? 'primary' : 'outline-secondary' ?>" href="/direction?preset=<?= e($k) ?>&amp;ref=<?= e($ref) ?>"><?= e($l) ?></a><?php endforeach; ?>
  <form method="get" class="d-flex gap-1 m-0"><input type="hidden" name="preset" value="<?= e($preset) ?>"><input class="form-control form-control-sm" type="date" name="ref" value="<?= e($ref) ?>" aria-label="Date de référence"><button class="btn btn-sm btn-outline-primary" type="submit">Afficher</button></form>
</div>
<p class="text-muted">Période : du <?= e(date('d/m/Y', strtotime($from))) ?> au <?= e(date('d/m/Y', strtotime($to))) ?> — périmètre de vos antennes. Agrégats uniquement : aucun nom d'enfant, aucun contenu clinique.</p>

<div class="row g-3 mb-3">
  <?php foreach ($kpis as [$label, $val, $ico, $tone]): ?>
  <div class="col-6 col-xl-3"><div class="stat-tile <?= e($tone) ?>"><span class="ico"><?= icon($ico, 24) ?></span><span><span class="num d-block"><?= (int) $val ?></span><span class="lbl"><?= e($label) ?></span></span></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-8"><div class="card h-100"><div class="card-body">
    <h2 class="h6">Séances sur six mois</h2>
    <?= chart_columns($labels, [
        ['name' => 'Réalisées', 'class' => 'green', 'values' => array_column($d['trend'], 'REALISEE')],
        ['name' => 'Planifiées', 'class' => 'blue', 'values' => array_column($d['trend'], 'PLANIFIEE')],
        ['name' => 'Annulées', 'class' => 'orange', 'values' => array_column($d['trend'], 'ANNULEE')],
    ], 'Séances par mois et par statut') ?>
    <div class="legend"><span><i class="dot bar-green"></i>Réalisées</span><span><i class="dot bar-blue"></i>Planifiées</span><span><i class="dot bar-orange"></i>Annulées</span></div>
  </div></div></div>
  <div class="col-lg-4"><div class="card h-100"><div class="card-body">
    <h2 class="h6">Taux de réalisation</h2>
    <?php if ($rate === null): ?><p class="text-muted mb-0">Aucune séance programmée sur la période.</p>
    <?php else: ?>
      <div class="progress-ring"><div class="num"><?= (int) $rate ?> %</div><div class="small text-muted"><?= (int) $d['sessions']['REALISEE'] ?> réalisées sur <?= (int) $planned ?> programmées (hors annulées)</div></div>
      <div class="progress mt-2" role="progressbar" aria-label="Taux de réalisation" aria-valuenow="<?= (int) $rate ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-success w-<?= (int) (round($rate / 10) * 10) ?>"></div></div>
    <?php endif; ?>
  </div></div></div>
</div>

<div class="row g-3 mb-3">
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h2 class="h6">Séances réalisées par spécialité</h2>
    <?php if ($spParts === []): ?><p class="text-muted mb-0">Aucune séance réalisée sur la période.</p>
    <?php else: ?>
    <div class="d-flex align-items-center gap-3 flex-wrap">
      <?= chart_donut($spParts, 'Séances réalisées par spécialité') ?>
      <ul class="list-unstyled mb-0 legend-col"><?php foreach ($spParts as $p): ?><li><i class="dot bar-<?= e($p['class']) ?>"></i><?= e($p['label']) ?> <strong><?= (int) $p['value'] ?></strong></li><?php endforeach; ?></ul>
    </div>
    <?php endif; ?>
  </div></div></div>
  <div class="col-lg-6"><div class="card h-100"><div class="card-body">
    <h2 class="h6">Circuit des comptes rendus</h2>
    <?php foreach ($funnel as [$label, $val, $cls]): ?>
      <div class="hbar"><div class="d-flex justify-content-between small"><span><?= e($label) ?></span><strong><?= (int) $val ?></strong></div><div class="hbar-track"><div class="hbar-fill bar-<?= e($cls) ?> w-<?= (int) (round(100 * $val / $funnelMax / 5) * 5) ?>"></div></div></div>
    <?php endforeach; ?>
    <div class="small text-muted mt-2"><?= (int) $rec['en_attente'] ?> en attente de validation (tous délais confondus).</div>
  </div></div></div>
</div>

<?php if (isset($d['finance'])): $fin = $d['finance']; $finMax = max(1, $fin['factures'], $fin['encaisse'], $fin['impayes']); ?>
<div class="card mb-3"><div class="card-body">
  <h2 class="h6">Finances sur la période</h2>
  <?php foreach ([['Facturé', $fin['factures'], 'blue'], ['Encaissé', $fin['encaisse'], 'green'], ['Impayés échus', $fin['impayes'], 'orange']] as [$label, $val, $cls]): ?>
    <div class="hbar"><div class="d-flex justify-content-between small"><span><?= e($label) ?></span><strong><?= e($m((int) $val)) ?></strong></div><div class="hbar-track"><div class="hbar-fill bar-<?= e($cls) ?> w-<?= (int) (max(0, round(100 * $val / $finMax / 5) * 5)) ?>"></div></div></div>
  <?php endforeach; ?>
</div></div>
<?php endif; ?>

<?php
$cards = [
  'Enfants' => [['Nouveaux dossiers', $d['children']['nouveaux']], ['Admissions', $d['children']['admissions']]],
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
</div>
<div class="alert alert-light border small">Départements non encore informatisés : SMS. Les autres modules apparaissent ici selon vos droits.</div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
