<?php if ($v->can('admin.antennes.create') && $v->actor->scope->isAll()): ?>
<p><a class="btn btn-ec" href="/admin/antennes/new">Nouvelle antenne</a></p>
<?php endif; ?>
<div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Code</th><th>Nom</th><th>Adresse</th><th>Téléphone</th><th>Statut</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td><?= e($a['code']) ?></td><td><?= e($a['name']) ?><?= $a['is_headquarters'] ? ' <span class="badge text-bg-secondary">Siège</span>' : '' ?></td>
      <td><?= e($a['address']) ?></td><td><?= e($a['phone']) ?></td>
      <td><?= $a['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
      <td class="text-end"><?php if ($v->can('admin.antennes.update')): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/antennes/<?= e($a['uuid']) ?>">Modifier</a><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-muted text-center">Aucune antenne.</td></tr><?php endif; ?>
  </tbody></table></div>
