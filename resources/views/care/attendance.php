<form method="get" action="/school/attendance" class="d-flex flex-wrap gap-2 mb-3 no-print">
  <select class="form-select w-auto" name="group" aria-label="Classe ou groupe" required><option value="">— Classe / groupe —</option>
    <?php foreach ($groups as $g): ?><option value="<?= e($g['uuid']) ?>"<?= $group === $g['uuid'] ? ' selected' : '' ?>><?= e($g['antenne_name'] . ' · ' . $g['year_label'] . ' · ' . $g['name']) ?></option><?php endforeach; ?></select>
  <input class="form-control w-auto" type="date" name="date" value="<?= e($date) ?>" aria-label="Date"><button class="btn btn-outline-secondary" type="submit">Afficher</button>
</form>
<?php if ($sheet): ?>
<form method="post" action="/school/attendance"><?= $v->csrfField() ?><input type="hidden" name="group" value="<?= e($group) ?>"><input type="hidden" name="date" value="<?= e($date) ?>">
  <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Enfant</th><th>Statut</th><th>Retard (min)</th></tr></thead><tbody>
  <?php foreach ($sheet['rows'] as $c): ?>
    <tr><td><?= e($c['last_name'] . ' ' . $c['first_name']) ?></td>
      <td><select class="form-select w-auto" name="status[<?= e($c['uuid']) ?>]" aria-label="Statut"><?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>"<?= ($c['status'] ?? 'PRESENT') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td>
      <td><input class="form-control w-auto" type="number" min="0" max="480" name="late[<?= e($c['uuid']) ?>]" value="<?= e($c['minutes_late'] ?? '') ?>" aria-label="Minutes de retard"></td></tr>
  <?php endforeach; ?>
  <?php if ($sheet['rows'] === []): ?><tr><td colspan="3" class="text-muted text-center">Aucun enfant inscrit dans ce groupe.</td></tr><?php endif; ?>
  </tbody></table></div>
  <?php if ($canTake && $sheet['rows'] !== []): ?><button class="btn btn-ec" type="submit">Enregistrer l'appel</button><?php endif; ?>
</form>
<?php endif; ?>
