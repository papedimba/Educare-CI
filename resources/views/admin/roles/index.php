<div class="table-responsive mb-4"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Rôle</th><th>Type</th><th>Permissions</th><th>2FA obligatoire</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['label']) ?> <?= $r['is_system'] ? '<span class="badge text-bg-secondary">Système</span>' : '' ?></td>
      <td><?= $r['user_type'] === 'GUARDIAN' ? 'Portail parents' : 'Personnel' ?></td><td><?= e($r['perm_count']) ?></td>
      <td><?= $r['requires_mfa'] ? 'Oui' : 'Non' ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/admin/roles/<?= e($r['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?></tbody></table></div>
<?php if ($v->can('admin.roles.create')): ?>
<h2 class="h5">Nouveau rôle personnalisé</h2>
<form method="post" action="/admin/roles" class="col-lg-6">
  <?= $v->csrfField() ?>
  <div class="mb-3"><label class="form-label" for="label">Libellé</label>
    <input class="form-control<?= isset($errors['label']) ? ' is-invalid' : '' ?>" id="label" name="label" required maxlength="120"><div class="invalid-feedback"><?= e($errors['label'] ?? '') ?></div></div>
  <div class="mb-3"><label class="form-label" for="description">Description</label><input class="form-control" id="description" name="description" maxlength="255"></div>
  <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="requires_mfa" name="requires_mfa" value="1"><label class="form-check-label" for="requires_mfa">Double authentification obligatoire</label></div>
  <button class="btn btn-ec" type="submit">Créer</button>
</form>
<?php endif; ?>
