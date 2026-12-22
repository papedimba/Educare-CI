<div class="col-lg-7">
<p>Avec la double authentification, on vous demande à la connexion votre mot de passe <strong>et</strong> un code donné par une application sur votre téléphone.</p>
<p>État : <span class="badge text-bg-<?= $enabled ? 'success' : 'secondary' ?>"><?= $enabled ? 'Activée' : 'Désactivée' ?></span><?= $required ? ' <span class="badge text-bg-warning">Obligatoire pour votre rôle</span>' : '' ?></p>
<?php if (!$enabled): ?>
<a class="btn btn-ec" href="/mfa/setup">Activer</a>
<?php else: ?>
<p class="small text-muted">Codes de secours encore utilisables : <?= (int) $remaining ?>.</p>
<?php foreach ([
    'renew' => ['Changer de téléphone', 'Associez un nouvel appareil. L\'ancien reste valable tant que le nouveau code n\'est pas confirmé.', 'Changer de téléphone', 'btn-outline-secondary'],
    'codes' => ['Nouveaux codes de secours', 'Les anciens codes ne fonctionneront plus.', 'Créer de nouveaux codes', 'btn-outline-secondary'],
] + ($required ? [] : ['disable' => ['Désactiver', 'Votre compte ne sera plus protégé que par le mot de passe.', 'Désactiver', 'btn-outline-danger']]) as $action => [$heading, $help, $button, $class]): ?>
<div class="card mb-3"><div class="card-body">
  <h2 class="h6"><?= e($heading) ?></h2>
  <p class="small text-muted"><?= e($help) ?></p>
  <form method="post" action="/security/2fa" class="d-flex flex-wrap gap-2 align-items-end"><?= $v->csrfField() ?><input type="hidden" name="action" value="<?= e($action) ?>">
    <div><label class="form-label small" for="password_<?= e($action) ?>">Votre mot de passe</label><input class="form-control" type="password" id="password_<?= e($action) ?>" name="password" autocomplete="current-password" required></div>
    <button class="btn <?= e($class) ?>" type="submit"><?= e($button) ?></button>
  </form>
</div></div>
<?php endforeach; ?>
<?php endif; ?>
</div>
