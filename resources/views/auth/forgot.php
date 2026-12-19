<form method="post" action="/password/forgot">
  <?= $v->csrfField() ?>
  <div class="mb-3"><label class="form-label" for="email">Adresse e-mail</label>
    <input class="form-control" type="email" id="email" name="email" required autofocus maxlength="190"></div>
  <button class="btn btn-ec w-100" type="submit">Envoyer le lien</button>
  <div class="text-center mt-3"><a href="/login" class="small">Retour à la connexion</a></div>
</form>
