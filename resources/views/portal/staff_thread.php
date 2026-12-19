<div class="small text-muted mb-2">Enfant : <a href="/children/<?= e($thread['child_uuid']) ?>"><?= e($thread['matricule'] . ' ' . $thread['last_name'] . ' ' . $thread['first_name']) ?></a> · Parent : <?= e($thread['g_last'] . ' ' . $thread['g_first']) ?> · Service : <?= e($services[$thread['service']] ?? $thread['service']) ?></div>
<?php foreach ($messages as $m): ?>
<div class="card mb-2 <?= $m['sender'] === 'STAFF' ? 'ms-4 border-primary' : 'me-4' ?>"><div class="card-body py-2">
  <div class="small text-muted"><?= $m['sender'] === 'STAFF' ? 'Établissement' : 'Parent' ?> · <?= e(App\Core\Time::local($m['created_at'])) ?></div>
  <div class="pre-wrap"><?= e($m['body']) ?></div></div></div>
<?php endforeach; ?>
<?php if ($thread['status'] === 'OPEN'): ?>
<form method="post" action="/portal-admin/messages/<?= e($thread['uuid']) ?>/reply" class="mt-3 col-lg-8"><?= $v->csrfField() ?>
  <label class="form-label" for="body">Répondre</label><textarea class="form-control" id="body" name="body" rows="3" maxlength="4000" required></textarea>
  <div class="form-text">Ne recopiez ici aucune donnée clinique : partagez-la par le dossier (acte journalisé).</div>
  <button class="btn btn-primary mt-2" type="submit">Envoyer</button></form>
<form method="post" action="/portal-admin/messages/<?= e($thread['uuid']) ?>/close" class="mt-2" data-confirm="Clore ce fil ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Clore le fil</button></form>
<?php endif; ?>
