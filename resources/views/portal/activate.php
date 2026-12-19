<?php if ($invalid): ?>
  <p>Ce lien d'invitation est invalide, déjà utilisé ou expiré. Demandez une nouvelle invitation au secrétariat de l'établissement.</p>
<?php else: ?>
  <p class="text-muted">Bonjour <?= e($inv['first_name'] . ' ' . $inv['last_name']) ?>. Choisissez un mot de passe pour <strong><?= e($inv['email']) ?></strong>.</p>
  <?php if ($errors): ?><div class="alert alert-danger"><?php foreach ($errors as $m): ?><div><?= e($m) ?></div><?php endforeach; ?></div><?php endif; ?>
  <form method="post" action="">
    <?= $v->csrfField() ?>
    <div class="mb-3"><label class="form-label" for="password">Mot de passe</label><input class="form-control" type="password" id="password" name="password" required autocomplete="new-password" minlength="12"><div class="form-text">12 caractères minimum.</div></div>
    <div class="mb-3"><label class="form-label" for="password_confirm">Confirmation</label><input class="form-control" type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password"></div>
    <button class="btn btn-primary w-100" type="submit">Créer mon espace</button>
  </form>
<?php endif; ?>
