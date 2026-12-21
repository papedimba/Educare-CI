<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Bulletins — <?= e($g['name']) ?> — <?= e($periods[$period] ?? $period) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<a class="btn btn-link ps-0 no-print" href="/school/groups/<?= e($g['uuid']) ?>">← <?= e($g['name']) ?></a>
<form method="get" action="/school/groups/<?= e($g['uuid']) ?>/reports" class="d-flex gap-2 mb-3 no-print"><select class="form-select w-auto" name="period" aria-label="Période"><?php foreach ($periods as $k => $l): ?><option value="<?= e($k) ?>"<?= $period === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><button class="btn btn-outline-secondary" type="submit">Afficher</button></form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Élève</th><th>Bulletin</th><th class="no-print"></th></tr></thead><tbody>
<?php foreach ($rows as $row): ?><tr><td><?= e($row['matricule'] . ' — ' . $row['name']) ?></td>
  <td><?= $row['status'] === null ? '<span class="text-muted">Non commencé</span>' : '<span class="badge text-bg-' . ($row['status'] === 'VALIDE' ? 'success' : 'secondary') . '">' . ($row['status'] === 'VALIDE' ? 'Validé' : 'Brouillon') . '</span>' ?><?= $row['published'] ? ' <span class="badge text-bg-warning">Publié aux parents</span>' : '' ?></td>
  <td class="text-end no-print"><a class="btn btn-sm btn-outline-secondary" href="/school/groups/<?= e($g['uuid']) ?>/reports/<?= e($row['uuid']) ?>?period=<?= e($period) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="3" class="text-center text-muted">Aucun élève inscrit.</td></tr><?php endif; ?></tbody></table></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
