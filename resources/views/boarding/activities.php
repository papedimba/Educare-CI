<?php /** @var App\Core\View $v */ ?>
<form method="get" action="/boarding/activities" class="d-flex gap-2 mb-3 no-print"><input class="form-control w-auto" type="date" name="from" value="<?= e($from) ?>" aria-label="Début"><button class="btn btn-outline-secondary" type="submit">Afficher 14 jours</button></form>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Date</th><th>Horaire</th><th>Activité</th><th>Animateur</th><th>Antenne</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $t): ?>
    <tr<?= $t['status'] === 'ANNULE' ? ' class="text-decoration-line-through text-muted"' : '' ?>><td><?= e(fr_day($t['activity_date'])) ?></td><td><?= e(substr((string) $t['start_time'], 0, 5) . '–' . substr((string) $t['end_time'], 0, 5)) ?></td>
      <td><?= e($t['title']) ?><?= $t['description'] ? '<div class="small text-muted pre-wrap">' . e($t['description']) . '</div>' : '' ?></td><td><?= e((string) ($t['leader'] ?? '—')) ?></td><td><?= e($t['antenne_name']) ?></td>
      <td class="text-end"><?php if ($canManage && $t['status'] === 'PLANIFIE'): ?><form method="post" action="/boarding/activities/<?= e($t['uuid']) ?>/cancel"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-muted">Aucune activité.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print"><div class="card-header">Planifier une activité</div><div class="card-body">
<form method="post" action="/boarding/activities" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="activity_date">Date</label><input class="form-control" type="date" id="activity_date" name="activity_date" required></div>
  <div class="col-md-3"><label class="form-label" for="start_time">Début</label><input class="form-control" type="time" id="start_time" name="start_time" required></div>
  <div class="col-md-3"><label class="form-label" for="end_time">Fin</label><input class="form-control" type="time" id="end_time" name="end_time" required></div>
  <div class="col-md-6"><label class="form-label" for="title">Titre</label><input class="form-control" id="title" name="title" maxlength="150" required></div>
  <div class="col-md-6"><label class="form-label" for="description">Description</label><input class="form-control" id="description" name="description" maxlength="500"></div>
  <div class="col-12"><div class="form-text">Ne saisissez aucun nom ni donnée d'enfant ici.</div><button class="btn btn-ec mt-2" type="submit">Planifier</button></div>
</form></div></div>
<?php endif; ?>
