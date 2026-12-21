<?php /** @var App\Core\View $v */ ?>
<div class="card mb-3"><div class="card-body"><a href="/support/groups/<?= e($s['group_uuid']) ?>"><?= e($s['group_name']) ?></a> · <?= e(fr_day($s['session_date']) . ' ' . substr((string) $s['start_time'], 0, 5) . '–' . substr((string) $s['end_time'], 0, 5)) ?><?= $s['topic'] ? ' · ' . e($s['topic']) : '' ?><?= $s['status'] === 'ANNULEE' ? ' · <strong>annulée</strong>' : '' ?></div></div>
<form method="post" action="/support/sessions/<?= e($s['uuid']) ?>/attendance"><?= $v->csrfField() ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Enfant</th><th>Présence</th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?><tr><td><?= e($x['matricule'] . ' · ' . $x['last_name'] . ' ' . $x['first_name']) ?></td>
    <td><select class="form-select w-auto" name="status[<?= e($x['uuid']) ?>]" aria-label="Présence de <?= e($x['first_name'] . ' ' . $x['last_name']) ?>"<?= $canTeach && $s['status'] === 'PLANIFIEE' ? '' : ' disabled' ?>><option value="">—</option>
      <?php foreach ($labels as $k => $l): ?><option value="<?= e($k) ?>"<?= $x['attendance'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></td></tr><?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="2" class="text-center text-muted">Aucun enfant dans l'atelier.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canTeach && $s['status'] === 'PLANIFIEE' && $rows !== []): ?><button class="btn btn-ec" type="submit">Enregistrer l'appel</button><?php endif; ?>
</form>
<?php if ($canTeach && $s['status'] === 'PLANIFIEE'): ?><form method="post" action="/support/sessions/<?= e($s['uuid']) ?>/cancel" class="mt-3 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler la séance</button></form><?php endif; ?>
