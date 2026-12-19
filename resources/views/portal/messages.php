<?php $err = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<form method="post" action="/portal/children/<?= e($link['uuid']) ?>/messages" class="card card-body mb-4">
  <?= $v->csrfField() ?>
  <h2 class="h6">Nouveau message</h2>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <div class="row g-2">
    <div class="col-md-4"><label class="form-label" for="service">Service</label><select class="form-select<?= $err('service') ?>" id="service" name="service" required><?php foreach ($services as $k => $l): ?><option value="<?= e($k) ?>"<?= ($input['service'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-8"><label class="form-label" for="subject">Objet</label><input class="form-control<?= $err('subject') ?>" id="subject" name="subject" maxlength="160" required value="<?= e($input['subject'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label" for="body">Message</label><textarea class="form-control<?= $err('body') ?>" id="body" name="body" rows="4" maxlength="4000" required><?= e($input['body'] ?? '') ?></textarea></div>
  </div>
  <button class="btn btn-primary mt-3 align-self-start" type="submit">Envoyer</button>
  <div class="form-text">Ne communiquez pas de mot de passe. Les pièces jointes ne sont pas encore prises en charge.</div>
</form>
<ul class="list-group">
<?php foreach ($threads as $t): ?>
<li class="list-group-item d-flex justify-content-between"><a href="/portal/children/<?= e($link['uuid']) ?>/messages/<?= e($t['uuid']) ?>"><?= e($t['subject']) ?></a>
  <span class="small text-muted"><?= e($services[$t['service']] ?? $t['service']) ?> · <?= e(App\Core\Time::local($t['last_message_at'])) ?><?= (int) $t['unread'] > 0 ? ' <span class="badge text-bg-primary">' . (int) $t['unread'] . ' nouveau(x)</span>' : '' ?><?= $t['status'] === 'CLOSED' ? ' · clos' : '' ?></span></li>
<?php endforeach; ?>
<?php if ($threads === []): ?><li class="list-group-item text-muted">Aucun message.</li><?php endif; ?>
</ul>
