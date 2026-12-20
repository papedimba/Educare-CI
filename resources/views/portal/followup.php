<?php $base = '/portal/children/' . $link['uuid'] . '/followups/' . $f['uuid']; $err = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<a class="btn btn-link ps-0" href="/portal/children/<?= e($link['uuid']) ?>/followups">← Suivis</a>
<div class="card mb-3"><div class="card-body">
  <div class="small text-muted"><?= e(App\Core\Time::local($f['occurred_at'])) ?></div>
  <h2 class="h5"><?= e($f['title']) ?></h2>
  <?php foreach ($f['fields'] as $label => $txt): ?><h3 class="h6"><?= e($label) ?></h3><p class="pre-wrap"><?= e($txt) ?></p><?php endforeach; ?>
  <?php if ($f['text'] !== ''): ?><?= $f['fields'] ? '<h3 class="h6">Observations</h3>' : '' ?><p class="pre-wrap"><?= e($f['text']) ?></p><?php endif; ?>
</div></div>
<?php if ($f['read_at'] === null): ?>
<form method="post" action="<?= e($base) ?>/read" class="mb-3"><?= $v->csrfField() ?><button class="btn btn-outline-success" type="submit">Je confirme avoir lu ce compte rendu</button></form>
<?php else: ?><p class="small text-success">Lecture confirmée le <?= e(App\Core\Time::local($f['read_at'])) ?>.</p><?php endif; ?>
<?php foreach ($f['replies'] as $q): ?>
<div class="card mb-2 ms-4 border-primary"><div class="card-body py-2"><div class="small text-muted"><?= e(['REPONSE' => 'Votre réponse', 'DOMICILE' => 'Évolution à la maison', 'SIGNALEMENT' => 'Signalement'][$q['kind']] ?? $q['kind']) ?> · <?= e(App\Core\Time::local($q['created_at'])) ?></div><div class="pre-wrap"><?= e($q['body']) ?></div></div></div>
<?php endforeach; ?>
<?php if (!empty($link['perms']['portal.followups.reply'])): ?>
<form method="post" action="<?= e($base) ?>/reply" class="card card-body mt-3"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <div class="mb-2"><label class="form-label" for="kind">Type de message</label><select class="form-select<?= $err('kind') ?>" id="kind" name="kind"><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"<?= ($input['kind'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="mb-2"><label class="form-label" for="body">Votre message</label><textarea class="form-control<?= $err('body') ?>" id="body" name="body" rows="4" maxlength="3000" required><?= e($input['body'] ?? '') ?></textarea></div>
  <button class="btn btn-primary align-self-start" type="submit">Envoyer</button>
  <div class="form-text">Ce message est transmis au professionnel et conservé dans le dossier. En cas d'urgence, appelez l'établissement.</div>
</form>
<?php endif; ?>
