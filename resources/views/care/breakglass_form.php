<div class="alert alert-warning">Ce dossier est réservé à l'équipe de suivi (matricule <strong><?= e($matricule) ?></strong>).
  En cas d'urgence uniquement, vous pouvez demander un <strong>accès exceptionnel</strong> : lecture seule, 4 heures, motif obligatoire, journalisé et relu par la direction.</div>
<form method="post" action="/care/children/<?= e($uuid) ?>/breakglass" class="col-lg-6"><?= $v->csrfField() ?>
  <label class="form-label" for="reason">Motif de l'urgence</label>
  <textarea class="form-control mb-2" id="reason" name="reason" rows="3" required minlength="15" maxlength="500"></textarea>
  <button class="btn btn-danger" type="submit">Demander l'accès exceptionnel</button> <a class="btn btn-link" href="/care/children">Annuler</a>
</form>
