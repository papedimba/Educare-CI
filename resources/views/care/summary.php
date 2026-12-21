<?php $labels = ['PLANIFIEE' => 'Planifiées', 'REALISEE' => 'Réalisées', 'ANNULEE' => 'Annulées']; ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Synthèse de suivi — <?= e($ch['matricule']) ?></div></div>
<a class="btn btn-link ps-0 no-print" href="/care/children/<?= e($ch['uuid']) ?>">← Dossier</a>
<p class="text-muted"><?= e($ch['matricule'] . ' — ' . $ch['last_name'] . ' ' . $ch['first_name']) ?> · du <?= e(date('d/m/Y', strtotime($d['from']))) ?> au <?= e(date('d/m/Y', strtotime($d['to']))) ?></p>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <?php foreach (['week' => 'Semaine', 'month' => 'Mois', 'quarter' => 'Trimestre', 'year' => 'Année'] as $k => $l): ?><a class="btn btn-sm btn-<?= $preset === $k ? 'primary' : 'outline-secondary' ?>" href="/care/children/<?= e($ch['uuid']) ?>/summary?preset=<?= e($k) ?>&amp;ref=<?= e($ref) ?>"><?= e($l) ?></a><?php endforeach; ?>
  <form method="get" class="d-flex gap-1 m-0"><input type="hidden" name="preset" value="<?= e($preset) ?>"><input class="form-control form-control-sm" type="date" name="ref" value="<?= e($ref) ?>" aria-label="Date de référence"><button class="btn btn-sm btn-outline-secondary" type="submit">Aller</button></form>
  <button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button>
  <?php if ($canBilan): ?><a class="btn btn-sm btn-ec" href="/care/children/<?= e($ch['uuid']) ?>/records/new?kind=BILAN&amp;period_start=<?= e($d['from']) ?>&amp;period_end=<?= e($d['to']) ?>">Rédiger le bilan de cette période</a><?php endif; ?>
</div>
<div class="alert alert-light border small">Faits agrégés à partir des données saisies. Aucune interprétation automatique : l'analyse et les recommandations relèvent du professionnel (bilan).</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card h-100"><div class="card-body"><h2 class="h6">Séances de rééducation</h2><?php foreach ($labels as $k => $l): ?><div><?= e($l) ?> : <strong><?= (int) $d['sessions'][$k] ?></strong></div><?php endforeach; ?>
    <div class="small text-muted mt-1">Présent(e) <?= (int) $d['presence']['PRESENT'] ?> · absent(e) <?= (int) $d['presence']['ABSENT'] ?> · excusé(e) <?= (int) $d['presence']['EXCUSE'] ?></div></div></div></div>
  <div class="col-md-4"><div class="card h-100"><div class="card-body"><h2 class="h6">Présence en classe/groupe</h2><div>Présent(e) : <strong><?= (int) $d['school']['PRESENT'] ?></strong></div><div>Absent(e) : <strong><?= (int) $d['school']['ABSENT'] ?></strong></div><div>Retard : <strong><?= (int) $d['school']['RETARD'] ?></strong> · excusé(e) : <strong><?= (int) $d['school']['EXCUSE'] ?></strong></div></div></div></div>
  <div class="col-md-4"><div class="card h-100"><div class="card-body"><h2 class="h6">Écrits validés</h2><?php foreach ($d['by_kind'] as $k => $n): ?><div><?= e($kinds[$k] ?? $k) ?> : <strong><?= (int) $n ?></strong></div><?php endforeach; ?><?php if (!$d['by_kind']): ?><div class="text-muted">Aucun.</div><?php endif; ?></div></div></div>
</div>
<h2 class="h6">Éléments rapportés</h2>
<?php foreach ($d['records'] as $x): ?>
<div class="card mb-2"><div class="card-body py-2"><div class="small text-muted"><?= e(fr_dt($x['occurred_at'])) ?> · <?= e($kinds[$x['kind']] ?? $x['kind']) ?></div><strong><?= e($x['title']) ?></strong>
  <?php foreach (['progress' => 'Progrès', 'difficulties' => 'Difficultés', 'recommendations' => 'Recommandations'] as $k => $l): if ($x[$k] !== ''): ?><div class="small"><span class="fw-semibold"><?= e($l) ?> :</span> <?= e($x[$k]) ?></div><?php endif; endforeach; ?></div></div>
<?php endforeach; ?>
<?php if (!$d['records']): ?><p class="text-muted">Aucun écrit validé sur la période.</p><?php endif; ?>
<p class="print-only small"><strong>Document confidentiel</strong> — données sensibles, à ne pas diffuser. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
