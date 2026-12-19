<?php $isNew = empty($a['uuid']); ?>
<form method="post" action="<?= e($action) ?>" class="col-lg-6">
  <?= $v->csrfField() ?>
  <?php if ($isNew): ?>
  <div class="mb-3"><label class="form-label" for="code">Code (majuscules, chiffres, - _)</label>
    <input class="form-control<?= isset($errors['code']) ? ' is-invalid' : '' ?>" id="code" name="code" value="<?= e($a['code'] ?? '') ?>" required maxlength="30">
    <div class="invalid-feedback"><?= e($errors['code'] ?? '') ?></div></div>
  <?php else: ?>
  <p class="text-muted">Code : <strong><?= e($a['code']) ?></strong> (non modifiable)</p>
  <?php endif; ?>
  <?php foreach (['name' => ['Nom', true], 'address' => ['Adresse', false], 'phone' => ['Téléphone', false]] as $f => [$label, $req]): ?>
  <div class="mb-3"><label class="form-label" for="<?= e($f) ?>"><?= e($label) ?></label>
    <input class="form-control<?= isset($errors[$f]) ? ' is-invalid' : '' ?>" id="<?= e($f) ?>" name="<?= e($f) ?>" value="<?= e($a[$f] ?? '') ?>" <?= $req ? 'required' : '' ?> maxlength="190">
    <div class="invalid-feedback"><?= e($errors[$f] ?? '') ?></div></div>
  <?php endforeach; ?>
  <?php if (!$isNew): ?>
  <div class="form-check mb-3"><input class="form-check-input<?= isset($errors['is_active']) ? ' is-invalid' : '' ?>" type="checkbox" id="is_active" name="is_active" value="1" <?= !empty($a['is_active']) ? 'checked' : '' ?>>
    <label class="form-check-label" for="is_active">Antenne active</label><div class="invalid-feedback"><?= e($errors['is_active'] ?? '') ?></div></div>
  <?php endif; ?>
  <button class="btn btn-ec" type="submit">Enregistrer</button> <a class="btn btn-link" href="/admin/antennes">Annuler</a>
</form>
