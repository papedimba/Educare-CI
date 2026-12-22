<?php $isNew = empty($u['uuid']); $guardian = ($u['user_type'] ?? '') === 'GUARDIAN'; ?>
<form method="post" action="<?= e($action) ?>" class="col-lg-8">
  <?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger">Le formulaire contient des erreurs.</div><?php endif; ?>
  <div class="mb-3"><label class="form-label" for="email">Adresse e-mail</label>
    <input class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" type="email" id="email" name="email" value="<?= e($u['email'] ?? '') ?>" <?= $isNew ? 'required' : 'disabled' ?> maxlength="190">
    <div class="invalid-feedback"><?= e($errors['email'] ?? '') ?></div></div>
  <div class="mb-3"><label class="form-label" for="display_name">Nom affiché</label>
    <input class="form-control<?= isset($errors['display_name']) ? ' is-invalid' : '' ?>" id="display_name" name="display_name" value="<?= e($u['display_name'] ?? '') ?>" required maxlength="190">
    <div class="invalid-feedback"><?= e($errors['display_name'] ?? '') ?></div></div>
  <?php if ($guardian): ?><p class="text-muted">Compte parent : ses droits se règlent sur la fiche de l'enfant, pas avec des rôles.</p>
  <?php elseif (!$self): ?>
  <fieldset class="mb-3"><legend class="form-label fs-6">Rôles</legend>
    <?php foreach ($roleOptions as $r): ?>
      <div class="form-check"><input class="form-check-input<?= isset($errors['roles']) ? ' is-invalid' : '' ?>" type="checkbox" name="roles[]" id="r_<?= e($r['uuid']) ?>" value="<?= e($r['uuid']) ?>" <?= in_array($r['uuid'], $selRoles, true) ? 'checked' : '' ?>>
        <label class="form-check-label" for="r_<?= e($r['uuid']) ?>"><?= e($r['label']) ?></label></div>
    <?php endforeach; ?>
    <?php if (isset($errors['roles'])): ?><div class="text-danger small"><?= e($errors['roles']) ?></div><?php endif; ?>
    <div class="form-text">Seuls les rôles dont toutes les permissions vous appartiennent sont proposés.</div>
  </fieldset>
  <fieldset class="mb-3"><legend class="form-label fs-6">Antennes autorisées</legend>
    <?php if ($canAll): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="antennes[]" id="a_all" value="ALL" <?= in_array('ALL', $selAntennes, true) ? 'checked' : '' ?>><label class="form-check-label" for="a_all">Toutes les antennes (direction centrale)</label></div>
    <?php endif; ?>
    <?php foreach ($antenneOptions as $a): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="antennes[]" id="a_<?= e($a['uuid']) ?>" value="<?= e($a['uuid']) ?>" <?= in_array($a['uuid'], $selAntennes, true) ? 'checked' : '' ?>>
        <label class="form-check-label" for="a_<?= e($a['uuid']) ?>"><?= e($a['name']) ?></label></div>
    <?php endforeach; ?>
    <?php if (isset($errors['antennes'])): ?><div class="text-danger small"><?= e($errors['antennes']) ?></div><?php endif; ?>
  </fieldset>
  <?php else: ?><p class="text-muted">Vous ne pouvez pas modifier vos propres rôles ni antennes.</p><?php endif; ?>
  <?php if (!$isNew): ?>
  <div class="mb-3"><label class="form-label" for="status">Statut</label>
    <select class="form-select<?= isset($errors['status']) ? ' is-invalid' : '' ?>" id="status" name="status">
      <option value="ACTIVE" <?= ($u['status'] ?? '') === 'ACTIVE' ? 'selected' : '' ?>>Actif</option>
      <option value="DISABLED" <?= ($u['status'] ?? '') === 'DISABLED' ? 'selected' : '' ?>>Désactivé</option>
    </select><div class="invalid-feedback"><?= e($errors['status'] ?? '') ?></div></div>
  <?php endif; ?>
  <button class="btn btn-ec" type="submit">Enregistrer</button> <a class="btn btn-link" href="/admin/users">Annuler</a>
</form>
<?php if (!$isNew && !$self): ?>
<hr class="my-4">
<div class="d-flex flex-wrap gap-2">
  <form method="post" action="/admin/users/<?= e($u['uuid']) ?>/reset-password" data-confirm="Générer un nouveau mot de passe temporaire ?"><?= $v->csrfField() ?><button class="btn btn-outline-warning" type="submit">Réinitialiser le mot de passe</button></form>
  <form method="post" action="/admin/users/<?= e($u['uuid']) ?>/reset-mfa" data-confirm="Désactiver la double authentification de ce compte ?"><?= $v->csrfField() ?><button class="btn btn-outline-warning" type="submit">Réinitialiser la double authentification</button></form>
</div>
<?php endif; ?>
