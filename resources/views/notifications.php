<form method="post" action="/notifications/preferences" class="card card-body mb-3"><?= $v->csrfField() ?>
  <div class="form-check"><input class="form-check-input" type="checkbox" id="email" name="email" value="1"<?= $email ? ' checked' : '' ?>><label class="form-check-label" for="email">Recevoir aussi mes notifications par e-mail (message générique, sans donnée de santé)</label></div>
  <button class="btn btn-outline-secondary btn-sm align-self-start mt-2" type="submit">Enregistrer</button>
</form>
<form method="post" action="/notifications/read" class="mb-2"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Tout marquer comme lu</button></form>
<ul class="list-group">
<?php foreach ($rows as $n): ?>
<li class="list-group-item<?= $n['read_at'] === null ? ' fw-semibold' : '' ?>"><?php if ($n['link']): ?><a href="<?= e($n['link']) ?>"><?= e($n['subject']) ?></a><?php else: ?><?= e($n['subject']) ?><?php endif; ?>
  <div class="small text-muted"><?= e($n['body']) ?> · <?= e(App\Core\Time::local($n['created_at'])) ?></div></li>
<?php endforeach; ?>
<?php if ($rows === []): ?><li class="list-group-item text-muted">Aucune notification.</li><?php endif; ?>
</ul>
