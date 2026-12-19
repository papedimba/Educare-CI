<p class="text-muted small">Saisissez le code à 6 chiffres de votre application d'authentification, ou un code de secours.</p>
<form method="post" action="/mfa">
  <?= $v->csrfField() ?>
  <div class="mb-3"><label class="form-label" for="code">Code</label>
    <input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus maxlength="12"></div>
  <button class="btn btn-ec w-100" type="submit">Valider</button>
</form>
