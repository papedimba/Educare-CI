<?php /** @var App\Core\View $v */ ?>
<h2 class="h5">Accompagnements de familles</h2>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Enfant</th><th>Coach</th><th>Ouvert le</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($cases as $x): ?>
    <tr><td><?= e($x['matricule'] . ' · ' . $x['last_name'] . ' ' . $x['first_name']) ?></td><td><?= e($x['coach_name']) ?></td><td><?= e(fr_day($x['opened_on'])) ?></td><td><?= e($x['status'] === 'OUVERT' ? 'Ouvert' : 'Clos le ' . fr_day($x['closed_on'])) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/coaching/cases/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($cases === []): ?><tr><td colspan="5" class="text-center text-muted">Aucun accompagnement.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card mb-4 no-print"><div class="card-header">Ouvrir un accompagnement</div><div class="card-body">
<form method="post" action="/coaching/cases" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-4"><label class="form-label" for="child">Enfant</label><select class="form-select" id="child" name="child" required><?php foreach ($children as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' · ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="coach">Coach</label><select class="form-select" id="coach" name="coach" required><?php foreach ($coaches as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-5"><label class="form-label" for="goal">Objectif (besoins de la famille, aucun diagnostic)</label><input class="form-control" id="goal" name="goal" maxlength="500" required></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Ouvrir</button></div>
</form></div></div>
<?php endif; ?>

<h2 class="h5">Formations parentales</h2>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Date</th><th>Formation</th><th>Antenne</th><th>Formateur</th><th>Tarif</th><th>Inscrits</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($workshops as $x): ?>
    <tr><td><?= e(fr_day($x['workshop_date']) . ' ' . substr((string) $x['start_time'], 0, 5)) ?></td><td><?= e($x['title']) ?></td><td><?= e($x['antenne_name']) ?></td><td><?= e((string) ($x['trainer_name'] ?? '—')) ?></td><td><?= e((int) $x['fee'] > 0 ? number_format((int) $x['fee'], 0, ',', ' ') . ' FCFA' : 'Gratuit') ?></td><td><?= e($x['registered'] . ' / ' . $x['capacity']) ?></td><td><?= e($x['status'] === 'PLANIFIE' ? 'Planifiée' : 'Annulée') ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/coaching/workshops/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($workshops === []): ?><tr><td colspan="8" class="text-center text-muted">Aucune formation.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print"><div class="card-header">Nouvelle formation parentale</div><div class="card-body">
<form method="post" action="/coaching/workshops" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="wantenne">Antenne</label><select class="form-select" id="wantenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-5"><label class="form-label" for="title">Titre</label><input class="form-control" id="title" name="title" maxlength="150" required></div>
  <div class="col-md-2"><label class="form-label" for="theme">Thème</label><input class="form-control" id="theme" name="theme" maxlength="100"></div>
  <div class="col-md-2"><label class="form-label" for="capacity">Places</label><input class="form-control" type="number" min="1" max="300" id="capacity" name="capacity" required></div>
  <div class="col-md-3"><label class="form-label" for="workshop_date">Date</label><input class="form-control" type="date" id="workshop_date" name="workshop_date" required></div>
  <div class="col-md-2"><label class="form-label" for="start_time">Début</label><input class="form-control" type="time" id="start_time" name="start_time" required></div>
  <div class="col-md-2"><label class="form-label" for="end_time">Fin</label><input class="form-control" type="time" id="end_time" name="end_time" required></div>
  <div class="col-md-5"><label class="form-label" for="location">Lieu</label><input class="form-control" id="location" name="location" maxlength="150"></div>
  <div class="col-md-4"><label class="form-label" for="trainer">Formateur</label><select class="form-select" id="trainer" name="trainer"><option value="">—</option><?php foreach ($coaches as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="fee">Tarif (FCFA, vide = gratuit)</label><input class="form-control" id="fee" name="fee" inputmode="numeric" maxlength="12"></div>
  <div class="col-md-9"><label class="form-label" for="connection_url">Lien de connexion (facultatif, https)</label><input class="form-control" type="url" id="connection_url" name="connection_url" maxlength="255"></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Créer</button></div>
</form></div></div>
<?php endif; ?>
