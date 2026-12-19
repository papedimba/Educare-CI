<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<?php if ($forced): ?><div class="alert alert-warning">Vous devez choisir un nouveau mot de passe avant de continuer.</div><?php endif; ?>
<form method="post" action="/password/change" class="col-md-6">
  <?= $v->csrfField() ?>
  <?php if (!$forced): ?>
  <div class="mb-3"><label class="form-label" for="current_password">Mot de passe actuel</label>
    <input class="form-control" type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
  <?php endif; ?>
  <div class="mb-3"><label class="form-label" for="new_password">Nouveau mot de passe</label>
    <input class="form-control" type="password" id="new_password" name="new_password" required minlength="12" autocomplete="new-password">
    <div class="form-text">12 caractères minimum. Une phrase de passe longue est recommandée.</div></div>
  <div class="mb-3"><label class="form-label" for="new_password_confirm">Confirmation</label>
    <input class="form-control" type="password" id="new_password_confirm" name="new_password_confirm" required autocomplete="new-password"></div>
  <button class="btn btn-ec" type="submit">Enregistrer</button>
</form>
