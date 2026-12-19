<?php
$f = static fn (string $k): string => (string) ($ch[$k] ?? '');
$inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : '';
?>
<form method="post" action="<?= e($action) ?>" class="col-lg-8">
  <?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger">Le formulaire contient des erreurs.</div><?php endif; ?>
  <?php if ($isNew): ?>
  <div class="mb-3"><label class="form-label" for="antenne">Antenne</label>
    <select class="form-select<?= $inv('antenne') ?>" id="antenne" name="antenne" required>
      <option value="">— Choisir —</option>
      <?php foreach ($antenneOptions as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $f('antenne') === $a['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?>
    </select><div class="invalid-feedback"><?= e($errors['antenne'] ?? '') ?></div></div>
  <?php endif; ?>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="last_name">Nom</label>
      <input class="form-control<?= $inv('last_name') ?>" id="last_name" name="last_name" value="<?= e($f('last_name')) ?>" required maxlength="100">
      <div class="invalid-feedback"><?= e($errors['last_name'] ?? '') ?></div></div>
    <div class="col-md-6"><label class="form-label" for="first_name">Prénoms</label>
      <input class="form-control<?= $inv('first_name') ?>" id="first_name" name="first_name" value="<?= e($f('first_name')) ?>" required maxlength="100">
      <div class="invalid-feedback"><?= e($errors['first_name'] ?? '') ?></div></div>
    <div class="col-md-6"><label class="form-label" for="birth_date">Date de naissance</label>
      <input class="form-control<?= $inv('birth_date') ?>" type="date" id="birth_date" name="birth_date" value="<?= e($f('birth_date')) ?>" required>
      <div class="invalid-feedback"><?= e($errors['birth_date'] ?? '') ?></div></div>
    <div class="col-md-6"><label class="form-label" for="sex">Sexe</label>
      <select class="form-select<?= $inv('sex') ?>" id="sex" name="sex" required>
        <option value="">—</option><option value="F"<?= $f('sex') === 'F' ? ' selected' : '' ?>>Féminin</option><option value="M"<?= $f('sex') === 'M' ? ' selected' : '' ?>>Masculin</option>
      </select><div class="invalid-feedback"><?= e($errors['sex'] ?? '') ?></div></div>
    <div class="col-md-6"><label class="form-label" for="birth_place">Lieu de naissance</label>
      <input class="form-control<?= $inv('birth_place') ?>" id="birth_place" name="birth_place" value="<?= e($f('birth_place')) ?>" maxlength="120"></div>
    <div class="col-md-6"><label class="form-label" for="nationality">Nationalité</label>
      <input class="form-control<?= $inv('nationality') ?>" id="nationality" name="nationality" value="<?= e($f('nationality')) ?>" maxlength="80"></div>
    <div class="col-md-6"><label class="form-label" for="languages">Langues parlées</label>
      <input class="form-control<?= $inv('languages') ?>" id="languages" name="languages" value="<?= e($f('languages')) ?>" maxlength="190"></div>
    <div class="col-md-6"><label class="form-label" for="address">Adresse</label>
      <input class="form-control<?= $inv('address') ?>" id="address" name="address" value="<?= e($f('address')) ?>" maxlength="255"></div>
  </div>
  <p class="form-text mt-3">Aucune donnée médicale ni clinique n'est saisie ici.</p>
  <button class="btn btn-ec" type="submit">Enregistrer</button>
  <a class="btn btn-link" href="<?= $isNew ? '/children' : e($action) ?>">Annuler</a>
</form>
