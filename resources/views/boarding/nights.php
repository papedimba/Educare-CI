<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Appel du soir — internat, nuit du <?= e(fr_day($date)) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<?php /** @var App\Core\View $v */ ?>
<form method="get" action="/boarding/nights" class="d-flex gap-2 mb-3 no-print">
  <input class="form-control w-auto" type="date" name="date" value="<?= e($date) ?>" aria-label="Date de la nuit"><button class="btn btn-outline-secondary" type="submit">Afficher</button>
</form>
<form method="post" action="/boarding/nights"><?= $v->csrfField() ?><input type="hidden" name="date" value="<?= e($date) ?>">
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Enfant</th><th>Statut de la nuit du <?= e(fr_day($date)) ?></th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td><?= e($a['matricule'] . ' · ' . $a['last_name'] . ' ' . $a['first_name']) ?></td>
      <td><span class="print-only"><?= e($labels[$a['night_status'] ?? ''] ?? '—') ?></span><select class="form-select w-auto no-print" name="status[<?= e($a['uuid']) ?>]" aria-label="Statut de <?= e($a['first_name'] . ' ' . $a['last_name']) ?>"<?= $canLog ? '' : ' disabled' ?>>
        <option value="">— non renseigné —</option>
        <?php foreach ($labels as $k => $l): ?><option value="<?= e($k) ?>"<?= $a['night_status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="2" class="text-center text-muted">Aucune admission à cette date.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canLog && $rows !== []): ?><button class="btn btn-ec no-print" type="submit">Enregistrer l'appel</button><?php endif; ?>
</form>
<div class="print-only print-signatures"><div>Le surveillant<br>(signature)</div><div>La direction<br>(visa)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
