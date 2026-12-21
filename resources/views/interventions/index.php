<?php /** @var App\Core\View $v */ ?>
<h2 class="h5">Missions</h2>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Date</th><th>Mission</th><th>Établissement</th><th>Statut</th><th>Rapport</th><th></th></tr></thead><tbody>
  <?php foreach ($missions as $x): ?>
    <tr><td><?= e(fr_day($x['mission_date']) . ' ' . substr((string) $x['start_time'], 0, 5)) ?></td><td><?= e($x['title']) ?></td><td><?= e($x['partner_name']) ?></td><td><?= e($statuses[$x['status']] ?? $x['status']) ?></td><td><?= e($x['report_status'] ? ($repStatuses[$x['report_status']] ?? $x['report_status']) : '—') ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/interventions/missions/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($missions === []): ?><tr><td colspan="6" class="text-center text-muted">Aucune mission.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card mb-4 no-print"><div class="card-header">Nouvelle mission</div><div class="card-body">
<form method="post" action="/interventions/missions" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-4"><label class="form-label" for="partner">Établissement</label><select class="form-select" id="partner" name="partner" required><?php foreach ($activePartners as $p): ?><option value="<?= e($p['uuid']) ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-8"><label class="form-label" for="title">Intitulé</label><input class="form-control" id="title" name="title" maxlength="150" required></div>
  <div class="col-md-3"><label class="form-label" for="mission_date">Date</label><input class="form-control" type="date" id="mission_date" name="mission_date" required></div>
  <div class="col-md-2"><label class="form-label" for="start_time">Début</label><input class="form-control" type="time" id="start_time" name="start_time" required></div>
  <div class="col-md-2"><label class="form-label" for="end_time">Fin</label><input class="form-control" type="time" id="end_time" name="end_time" required></div>
  <div class="col-md-12"><label class="form-label" for="objective">Objectif (sans nom d'enfant ni donnée de santé)</label><input class="form-control" id="objective" name="objective" maxlength="500"></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Créer la mission</button></div>
</form></div></div>

<h2 class="h5">Établissements partenaires</h2>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Nom</th><th>Type</th><th>Antenne</th><th>Contact</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($partners as $p): ?>
    <tr><td><?= e($p['name']) ?><?= $p['city'] ? ' · ' . e($p['city']) : '' ?></td><td><?= e($kinds[$p['kind']] ?? $p['kind']) ?></td><td><?= e($p['antenne_name']) ?></td><td><?= e(trim(($p['contact_name'] ?? '') . ' ' . ($p['contact_phone'] ?? '') . ' ' . ($p['contact_email'] ?? ''))) ?></td><td><?= e($p['status'] === 'ACTIF' ? 'Actif' : 'Inactif') ?></td>
      <td class="text-end"><form method="post" action="/interventions/partners/<?= e($p['uuid']) ?>/status"><?= $v->csrfField() ?><input type="hidden" name="active" value="<?= $p['status'] === 'ACTIF' ? '0' : '1' ?>"><button class="btn btn-sm btn-outline-secondary" type="submit"><?= $p['status'] === 'ACTIF' ? 'Désactiver' : 'Réactiver' ?></button></form></td></tr>
  <?php endforeach; ?>
  <?php if ($partners === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun établissement.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="card no-print"><div class="card-header">Nouvel établissement partenaire</div><div class="card-body">
<form method="post" action="/interventions/partners" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="pantenne">Antenne</label><select class="form-select" id="pantenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-5"><label class="form-label" for="name">Nom</label><input class="form-control" id="name" name="name" maxlength="160" required></div>
  <div class="col-md-2"><label class="form-label" for="kind">Type</label><select class="form-select" id="kind" name="kind" required><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label" for="city">Ville</label><input class="form-control" id="city" name="city" maxlength="80"></div>
  <div class="col-md-4"><label class="form-label" for="contact_name">Personne à contacter</label><input class="form-control" id="contact_name" name="contact_name" maxlength="120"></div>
  <div class="col-md-3"><label class="form-label" for="contact_phone">Téléphone</label><input class="form-control" id="contact_phone" name="contact_phone" maxlength="30"></div>
  <div class="col-md-5"><label class="form-label" for="contact_email">E-mail</label><input class="form-control" type="email" id="contact_email" name="contact_email" maxlength="160"></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Ajouter</button></div>
</form></div></div>
<?php endif; ?>
