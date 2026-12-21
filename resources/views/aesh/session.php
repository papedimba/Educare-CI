<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Feuille de présence — Formation AESH</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<?php /** @var App\Core\View $v */ ?>
<div class="card mb-3"><div class="card-body"><a href="/aesh/cohorts/<?= e($s['cohort_uuid']) ?>"><?= e($s['cohort_name']) ?></a> · <?= e(fr_day($s['session_date']) . ' ' . substr((string) $s['start_time'], 0, 5) . '–' . substr((string) $s['end_time'], 0, 5)) ?><?= $s['course'] ? ' · ' . e($s['course']) : '' ?><?= $s['status'] === 'ANNULEE' ? ' · <strong>annulée</strong>' : '' ?></div></div>
<form method="post" action="/aesh/sessions/<?= e($s['uuid']) ?>/attendance"><?= $v->csrfField() ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Apprenant</th><th>Présence</th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?><tr><td><?= e($x['last_name'] . ' ' . $x['first_name']) ?></td>
    <td><span class="print-only"><?= e($labels[$x['attendance'] ?? ''] ?? '—') ?></span><select class="form-select w-auto no-print" name="status[<?= e($x['uuid']) ?>]" aria-label="Présence de <?= e($x['first_name'] . ' ' . $x['last_name']) ?>"<?= $canTeach && $s['status'] === 'PLANIFIEE' ? '' : ' disabled' ?>><option value="">—</option>
      <?php foreach ($labels as $k => $l): ?><option value="<?= e($k) ?>"<?= $x['attendance'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td></tr><?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="2" class="text-center text-muted">Aucun apprenant admis.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canTeach && $s['status'] === 'PLANIFIEE' && $rows !== []): ?><button class="btn btn-ec no-print" type="submit">Enregistrer l'appel</button><?php endif; ?>
</form>
<?php if ($canManage && $s['status'] === 'PLANIFIEE'): ?><form method="post" action="/aesh/sessions/<?= e($s['uuid']) ?>/cancel" class="mt-3 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler la séance</button></form><?php endif; ?>
<div class="print-only print-signatures"><div>L'enseignant / l'encadrant<br>(signature)</div><div>La direction<br>(visa)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
