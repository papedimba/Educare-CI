<div class="small text-muted mb-2"><?= e($services[$thread['service']] ?? $thread['service']) ?><?= $thread['status'] === 'CLOSED' ? ' · fil clos' : '' ?></div>
<?php foreach ($messages as $m): ?>
<div class="card mb-2 <?= $m['sender'] === 'GUARDIAN' ? 'ms-4 border-primary' : 'me-4' ?>"><div class="card-body py-2">
  <div class="small text-muted"><?= $m['sender'] === 'GUARDIAN' ? 'Vous' : 'Établissement' ?> · <?= e(App\Core\Time::local($m['created_at'])) ?></div>
  <div class="pre-wrap"><?= e($m['body']) ?></div>
</div></div>
<?php endforeach; ?>
<?php if ($thread['status'] === 'OPEN'): ?>
<form method="post" action="/portal/children/<?= e($link['uuid']) ?>/messages/<?= e($thread['uuid']) ?>" class="mt-3"><?= $v->csrfField() ?>
  <label class="form-label" for="body">Répondre</label><textarea class="form-control" id="body" name="body" rows="3" maxlength="4000" required></textarea>
  <button class="btn btn-primary mt-2" type="submit">Envoyer</button></form>
<?php endif; ?>
