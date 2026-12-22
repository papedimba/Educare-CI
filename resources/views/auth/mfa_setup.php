<div class="card"><div class="card-body">
  <p>La vérification en deux étapes protège votre compte. Dans votre application d'authentification (Google Authenticator, Microsoft Authenticator, FreeOTP…), ajoutez un compte <strong>saisie manuelle</strong> avec cette clé (type : basé sur l'heure) :</p>
  <p class="secret-box p-3 bg-light border rounded"><?= e(chunk_split($secret, 4, ' ')) ?></p>
  <p class="small text-muted">Lien otpauth (pour les applications qui l'acceptent) : <code class="user-select-all"><?= e($uri) ?></code></p>
  <form method="post" action="/mfa/setup" class="mt-3">
    <?= $v->csrfField() ?>
    <div class="mb-3"><label class="form-label" for="code">Code à 6 chiffres affiché par l'application</label>
      <input class="form-control" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="8"></div>
    <button class="btn btn-ec" type="submit">Activer</button>
  </form>
</div></div>
