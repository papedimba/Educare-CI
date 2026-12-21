<?php /** @var App\Core\View $v */ ?>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Date</th><th>Événement</th><th>Type</th><th>Antenne</th><th>Tarif</th><th>Inscrits</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?>
    <tr><td><?= e(fr_day($x['event_date']) . ' ' . substr((string) $x['start_time'], 0, 5)) ?></td><td><?= e($x['title']) ?></td><td><?= e($kinds[$x['kind']] ?? $x['kind']) ?></td><td><?= e($x['antenne_name']) ?></td><td><?= e((int) $x['fee'] > 0 ? number_format((int) $x['fee'], 0, ',', ' ') . ' FCFA' : 'Gratuit') ?></td><td><?= e($x['registered'] . ' / ' . $x['capacity']) ?></td><td><?= e($x['status'] === 'PLANIFIE' ? 'Planifié' : 'Annulé') ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/leisure/events/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="8" class="text-center text-muted">Aucun événement.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print"><div class="card-header">Nouvel événement de loisirs</div><div class="card-body">
<form method="post" action="/leisure/events" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-5"><label class="form-label" for="title">Titre</label><input class="form-control" id="title" name="title" maxlength="150" required></div>
  <div class="col-md-2"><label class="form-label" for="kind">Type</label><select class="form-select" id="kind" name="kind" required><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="capacity">Places</label><input class="form-control" type="number" min="1" max="500" id="capacity" name="capacity" required></div>
  <div class="col-md-3"><label class="form-label" for="event_date">Date</label><input class="form-control" type="date" id="event_date" name="event_date" required></div>
  <div class="col-md-2"><label class="form-label" for="start_time">Début</label><input class="form-control" type="time" id="start_time" name="start_time" required></div>
  <div class="col-md-2"><label class="form-label" for="end_time">Fin</label><input class="form-control" type="time" id="end_time" name="end_time" required></div>
  <div class="col-md-5"><label class="form-label" for="location">Lieu</label><input class="form-control" id="location" name="location" maxlength="150"></div>
  <div class="col-md-9"><label class="form-label" for="description">Description (sans nom d'enfant ni donnée de santé)</label><input class="form-control" id="description" name="description" maxlength="500"></div>
  <div class="col-md-3"><label class="form-label" for="fee">Tarif (FCFA, vide = gratuit)</label><input class="form-control" id="fee" name="fee" inputmode="numeric" maxlength="13"></div>
  <div class="col-md-3"><label class="form-label" for="needs_authorization">Autorisation parentale</label><select class="form-select" id="needs_authorization" name="needs_authorization"><option value="1">Exigée</option><option value="0">Non exigée</option></select></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Créer</button></div>
</form></div></div>
<?php endif; ?>
