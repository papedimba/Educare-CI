<form method="post" action="/login" autocomplete="on">
  <?= $v->csrfField() ?>
  <div class="mb-3"><label class="form-label" for="email">Adresse e-mail</label>
    <input class="form-control" type="email" id="email" name="email" required autofocus autocomplete="username" maxlength="190"></div>
  <div class="mb-3"><label class="form-label" for="password">Mot de passe</label>
    <input class="form-control" type="password" id="password" name="password" required autocomplete="current-password"></div>
  <button class="btn btn-primary btn-lg w-100" type="submit">Se connecter</button>
  <div class="text-center mt-3"><a href="/password/forgot" class="small">Mot de passe oublié ?</a></div>
</form>
