<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print"><a class="btn btn-sm btn-outline-secondary" href="/aesh/candidates">Candidats</a></div>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Vague</th><th>Antenne</th><th>Dates</th><th>Apprenants</th><th>Candidatures</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?>
    <tr><td><?= e($c['name']) ?></td><td><?= e($c['antenne_name']) ?></td><td><?= e(fr_day($c['start_date']) . ' → ' . fr_day($c['end_date'])) ?></td><td><?= e($c['learners'] . ' / ' . $c['capacity']) ?></td><td><?= e((string) $c['pending']) ?></td>
      <td><span class="badge text-bg-secondary"><?= e($labels[$c['status']] ?? $c['status']) ?></span></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/aesh/cohorts/<?= e($c['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted">Aucune vague.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print"><div class="card-header">Nouvelle vague</div><div class="card-body">
<form method="post" action="/aesh/cohorts" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-4"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-8"><label class="form-label" for="name">Nom de la vague</label><input class="form-control" id="name" name="name" maxlength="120" required></div>
  <div class="col-md-3"><label class="form-label" for="start_date">Début</label><input class="form-control" type="date" id="start_date" name="start_date" required></div>
  <div class="col-md-3"><label class="form-label" for="end_date">Fin</label><input class="form-control" type="date" id="end_date" name="end_date" required></div>
  <div class="col-md-3"><label class="form-label" for="capacity">Capacité</label><input class="form-control" type="number" min="1" max="500" id="capacity" name="capacity" required></div>
  <div class="col-md-3"><label class="form-label" for="fee">Frais (FCFA, facultatif)</label><input class="form-control" id="fee" name="fee"></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Créer la vague</button></div>
</form></div></div>
<?php endif; ?>
