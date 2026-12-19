<div class="alert alert-warning"><strong>Mot de passe temporaire — affiché une seule fois.</strong> Transmettez-le à la personne par un canal sûr. Elle devra le changer à sa première connexion.</div>
<div class="card col-lg-6"><div class="card-body">
  <p class="mb-1">Identifiant : <strong><?= e($email) ?></strong></p>
  <p class="mb-3">Mot de passe : <span class="secret-box user-select-all"><?= e($password) ?></span></p>
  <a class="btn btn-ec no-print" href="/admin/users">Retour à la liste</a>
</div></div>
