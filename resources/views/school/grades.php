<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Feuille de notes — <?php foreach ($groups as $g) { if ($sel === $g['uuid']) { echo e($g['name'] . ' (' . $g['year_label'] . ') — '); } } ?><?= e($periods[$period] ?? $period) ?><?= $subject !== '' ? ' — ' . e($subject) : '' ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<form method="get" action="/school/grades" class="row g-2 mb-3 no-print">
  <div class="col-md-4"><label class="form-label small" for="group">Classe / groupe</label><select class="form-select" id="group" name="group"><option value="">—</option><?php foreach ($groups as $g): ?><option value="<?= e($g['uuid']) ?>"<?= $sel === $g['uuid'] ? ' selected' : '' ?>><?= e($g['name'] . ' — ' . $g['year_label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small" for="period">Période</label><select class="form-select" id="period" name="period"><?php foreach ($periods as $k => $l): ?><option value="<?= e($k) ?>"<?= $period === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small" for="subject">Matière</label><input class="form-control" id="subject" name="subject" list="subjects" value="<?= e($subject) ?>" maxlength="80"><datalist id="subjects"><?php foreach ($subjects as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></div>
  <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-secondary" type="submit">Afficher</button></div>
</form>
<?php if ($sheet): ?>
<p class="small text-muted no-print">Les commentaires saisis ici sont lus par les parents dès que le bulletin est publié.</p>
<form method="post" action="/school/grades"><?= $v->csrfField() ?>
  <input type="hidden" name="group" value="<?= e($sel) ?>"><input type="hidden" name="period" value="<?= e($period) ?>"><input type="hidden" name="subject" value="<?= e($subject) ?>">
  <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Élève</th><th>Note /20</th><th>Appréciation</th></tr></thead><tbody>
  <?php foreach ($sheet['rows'] as $row): ?><tr><td><?= e($row['matricule'] . ' — ' . $row['name']) ?></td>
    <td><span class="print-only"><?= e($row['score'] === '' ? '—' : $row['score']) ?></span><input class="form-control w-auto no-print" name="score[<?= e($row['uuid']) ?>]" value="<?= e($row['score']) ?>" inputmode="decimal" maxlength="5" size="5" aria-label="Note"<?= !$sheet['canGrade'] || $row['locked'] ? ' disabled' : '' ?>></td>
    <td><span class="print-only"><?= e($row['comment']) ?></span><input class="form-control no-print" name="comment[<?= e($row['uuid']) ?>]" value="<?= e($row['comment']) ?>" maxlength="1000" aria-label="Appréciation"<?= !$sheet['canGrade'] || $row['locked'] ? ' disabled' : '' ?>><?= $row['locked'] ? '<span class="small text-muted">Bulletin validé : verrouillé</span>' : '' ?></td></tr><?php endforeach; ?>
  <?php if ($sheet['rows'] === []): ?><tr><td colspan="3" class="text-center text-muted">Aucun élève inscrit dans cette classe.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($sheet['canGrade']): ?><button class="btn btn-ec no-print" type="submit">Enregistrer</button><?php endif; ?>
</form>
<?php elseif ($sel !== ''): ?><p class="text-muted">Choisissez une matière.</p><?php endif; ?>
<div class="print-only print-signatures"><div>L'enseignant<br>(signature)</div><div>La direction<br>(visa)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
