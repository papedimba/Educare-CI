<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" action="/password/reset/<?= e($token) ?>">
  <?= $v->csrfField() ?>
  <div class="mb-3"><label class="form-label" for="new_password">Nouveau mot de passe</label>
    <input class="form-control" type="password" id="new_password" name="new_password" required minlength="12" autocomplete="new-password"></div>
  <div class="mb-3"><label class="form-label" for="new_password_confirm">Confirmation</label>
    <input class="form-control" type="password" id="new_password_confirm" name="new_password_confirm" required autocomplete="new-password"></div>
  <button class="btn btn-ec w-100" type="submit">Enregistrer</button>
</form>
