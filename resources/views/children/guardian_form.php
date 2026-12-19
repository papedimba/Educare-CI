<?php $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; $f = static fn (string $k): string => (string) ($g[$k] ?? ''); ?>
<p class="text-muted">Enfant : <?= e($ch['matricule'] . ' — ' . $ch['last_name'] . ' ' . $ch['first_name']) ?></p>
<form method="post" action="/children/<?= e($ch['uuid']) ?>/guardians/<?= e($g['uuid']) ?>" class="col-lg-8">
  <?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger">Le formulaire contient des erreurs : <?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="last_name">Nom</label><input class="form-control<?= $inv('last_name') ?>" id="last_name" name="last_name" value="<?= e($f('last_name')) ?>" required maxlength="100"></div>
    <div class="col-md-6"><label class="form-label" for="first_name">Prénoms</label><input class="form-control<?= $inv('first_name') ?>" id="first_name" name="first_name" value="<?= e($f('first_name')) ?>" required maxlength="100"></div>
    <div class="col-md-6"><label class="form-label" for="phone">Téléphone</label><input class="form-control<?= $inv('phone') ?>" id="phone" name="phone" value="<?= e($f('phone')) ?>" required maxlength="25"></div>
    <div class="col-md-6"><label class="form-label" for="phone_alt">Autre téléphone</label><input class="form-control<?= $inv('phone_alt') ?>" id="phone_alt" name="phone_alt" value="<?= e($f('phone_alt')) ?>" maxlength="25"></div>
    <div class="col-md-6"><label class="form-label" for="email">E-mail</label><input class="form-control<?= $inv('email') ?>" type="email" id="email" name="email" value="<?= e($f('email')) ?>" maxlength="190"></div>
    <div class="col-md-6"><label class="form-label" for="profession">Profession</label><input class="form-control" id="profession" name="profession" value="<?= e($f('profession')) ?>" maxlength="120"></div>
    <div class="col-12"><label class="form-label" for="address">Adresse</label><input class="form-control" id="address" name="address" value="<?= e($f('address')) ?>" maxlength="255"></div>
    <div class="col-md-6"><label class="form-label" for="id_document_no">N° de pièce d'identité</label>
      <input class="form-control" id="id_document_no" name="id_document_no" value="" maxlength="60" autocomplete="off">
      <div class="form-text">Laisser vide pour conserver la valeur chiffrée existante.</div></div>
    <div class="col-md-6"><label class="form-label" for="relationship">Lien de parenté</label>
      <select class="form-select<?= $inv('relationship') ?>" id="relationship" name="relationship" required>
        <?php foreach ($relationships as $k => $l): ?><option value="<?= e($k) ?>"<?= $f('relationship') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-12"><label class="form-label" for="restriction_note">Restriction (ex. décision de justice)</label><input class="form-control" id="restriction_note" name="restriction_note" value="<?= e($f('restriction_note')) ?>" maxlength="500"></div>
  </div>
  <div class="mt-3">
    <div class="form-check"><input class="form-check-input" type="checkbox" id="auth" name="has_parental_authority" value="1"<?= !empty($g['has_parental_authority']) ? ' checked' : '' ?>><label class="form-check-label" for="auth">Autorité parentale</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" id="prim" name="is_primary" value="1"<?= !empty($g['is_primary']) ? ' checked' : '' ?>><label class="form-check-label" for="prim">Responsable principal</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" id="fin" name="is_financial_responsible" value="1"<?= !empty($g['is_financial_responsible']) ? ' checked' : '' ?>><label class="form-check-label" for="fin">Responsable financier</label></div>
  </div>
  <fieldset class="mt-3"><legend class="fs-6">Droits du portail parents (appliqués en Phase 5)</legend>
    <?php foreach ($portalPerms as $code => $label): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" id="p_<?= e($code) ?>" value="<?= e($code) ?>"<?= !empty($perms[$code]) ? ' checked' : '' ?>><label class="form-check-label" for="p_<?= e($code) ?>"><?= e($label) ?></label></div>
    <?php endforeach; ?>
    <div class="form-text">Les notes privées, évaluations confidentielles et données médicales ne sont jamais visibles par défaut.</div>
  </fieldset>
  <div class="mt-3"><button class="btn btn-ec" type="submit">Enregistrer</button> <a class="btn btn-link" href="/children/<?= e($ch['uuid']) ?>">Annuler</a></div>
</form>
