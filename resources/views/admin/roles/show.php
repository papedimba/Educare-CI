<p class="text-muted"><?= e($role['description'] ?? '') ?> Code : <code><?= e($role['code']) ?></code></p>
<?php if ($readonly): ?><div class="alert alert-info">Le rôle Super administrateur possède toutes les permissions et n'est pas modifiable.</div><?php endif; ?>
<form method="post" action="/admin/roles/<?= e($role['uuid']) ?>">
  <?= $v->csrfField() ?>
  <div class="row g-3">
  <?php foreach ($grouped as $module => $perms): ?>
    <div class="col-md-6"><div class="card h-100"><div class="card-header text-capitalize"><?= e($module) ?></div><div class="card-body">
      <?php foreach ($perms as $p): ?>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" id="p_<?= e($p['code']) ?>" value="<?= e($p['code']) ?>"
          <?= in_array($p['code'], $selected, true) ? 'checked' : '' ?> <?= ($readonly || !$v->can('admin.roles.update')) ? 'disabled' : '' ?>>
          <label class="form-check-label" for="p_<?= e($p['code']) ?>"><?= e($p['label']) ?><?= $p['is_sensitive'] ? ' <span class="badge text-bg-warning">sensible</span>' : '' ?><br><code class="small"><?= e($p['code']) ?></code></label></div>
      <?php endforeach; ?>
    </div></div></div>
  <?php endforeach; ?>
  </div>
  <?php if (!$readonly && $v->can('admin.roles.update')): ?><button class="btn btn-ec mt-3" type="submit">Enregistrer</button><?php endif; ?>
  <a class="btn btn-link mt-3" href="/admin/roles">Retour</a>
</form>
