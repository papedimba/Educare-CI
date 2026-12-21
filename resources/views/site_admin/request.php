<?php /** @var App\Core\View $v */ $d = $x['data']; ?>
<p><a href="/site-admin/requests" class="small">← Demandes</a></p>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($kinds[$x['kind']] ?? $x['kind']) ?></strong> · <?= e($x['antenne_name']) ?> · reçue le <?= e(fr_date((string) $x['created_at'], true)) ?> · <?= e($statuses[$x['status']] ?? $x['status']) ?><?= $x['handler'] ? ' (par ' . e($x['handler']) . ')' : '' ?></div>
  <dl class="row mt-3 mb-0">
    <dt class="col-sm-3">Nom</dt><dd class="col-sm-9"><?= e($d['name']) ?></dd>
    <dt class="col-sm-3">Téléphone</dt><dd class="col-sm-9"><?= e($d['phone'] !== '' ? $d['phone'] : '—') ?></dd>
    <dt class="col-sm-3">E-mail</dt><dd class="col-sm-9"><?= e($d['email'] !== '' ? $d['email'] : '—') ?></dd>
    <?php if ($x['kind'] === 'PREINSCRIPTION'): ?>
    <dt class="col-sm-3">Enfant</dt><dd class="col-sm-9"><?= e($d['child_first_name'] . ' · né(e) en ' . $d['child_birth_year']) ?></dd>
    <dt class="col-sm-3">Besoin</dt><dd class="col-sm-9"><?= e($needs[$d['need']] ?? $d['need']) ?></dd>
    <?php elseif ($x['kind'] === 'RDV'): ?>
    <dt class="col-sm-3">Objet</dt><dd class="col-sm-9"><?= e($purposes[$d['purpose']] ?? $d['purpose']) ?></dd>
    <dt class="col-sm-3">Moment</dt><dd class="col-sm-9"><?= e($periods[$d['period']] ?? $d['period']) ?><?= $d['wished_date'] !== '' ? ' · ' . e(fr_date($d['wished_date'])) : '' ?></dd>
    <?php endif; ?>
    <dt class="col-sm-3">Message</dt><dd class="col-sm-9 pre-wrap"><?= e($d['message'] !== '' ? $d['message'] : '—') ?></dd>
    <dt class="col-sm-3">Accord</dt><dd class="col-sm-9">Donné le <?= e(fr_date((string) $x['consent_at'], true)) ?></dd>
  </dl>
</div></div>
<div class="alert alert-light border small">Aucun dossier enfant n'est créé automatiquement : recontactez la famille, puis créez l'admission dans le module Enfants si elle se poursuit.</div>
<?php if ($x['status'] === 'NOUVELLE' || $x['status'] === 'EN_COURS'): ?>
<form method="post" action="/site-admin/requests/<?= e($x['uuid']) ?>/status" class="d-flex flex-wrap gap-2 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto flex-grow-1" name="status" aria-label="Nouveau statut"><?php if ($x['status'] === 'NOUVELLE'): ?><option value="EN_COURS">En cours de traitement</option><?php endif; ?><option value="TRAITEE">Traitée</option><option value="REJETEE">Rejetée (hors sujet ou indésirable)</option></select>
  <button class="btn btn-ec" type="submit">Mettre à jour</button></form>
<?php endif; ?>
