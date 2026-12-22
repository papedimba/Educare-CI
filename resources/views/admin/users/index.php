<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <form class="d-flex gap-2" method="get" action="/admin/users">
    <input class="form-control" type="search" name="q" aria-label="Rechercher un utilisateur" value="<?= e($q) ?>" placeholder="Rechercher nom ou e-mail" maxlength="100">
    <button class="btn btn-outline-secondary" type="submit">Rechercher</button>
  </form>
  <?php if ($v->can('admin.users.create')): ?><a class="btn btn-ec ms-auto" href="/admin/users/new">Nouvel utilisateur</a><?php endif; ?>
</div>
<div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Nom</th><th>E-mail</th><th>Rôles</th><th>Statut</th><th>2FA</th><th>Dernière connexion</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $u): ?>
    <tr><td><?= e($u['display_name']) ?></td><td><?= e($u['email']) ?></td><td class="small"><?= e($u['role_labels'] ?? '—') ?></td>
      <td><?= $u['status'] === 'ACTIVE' ? '<span class="badge text-bg-success">Actif</span>' : '<span class="badge text-bg-secondary">Désactivé</span>' ?></td>
      <td><?= $u['mfa_enabled'] ? 'Oui' : 'Non' ?></td><td class="small text-muted"><?= e(fr_dt($u['last_login_at']) ?? '—') ?></td>
      <td class="text-end"><?php if ($v->can('admin.users.update')): ?><a class="btn btn-sm btn-outline-secondary text-nowrap" href="/admin/users/<?= e($u['uuid']) ?>"><?= $u['user_type'] === 'GUARDIAN' ? 'Ouvrir' : 'Modifier (rôles)' ?></a><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted">Aucun utilisateur.</td></tr><?php endif; ?>
</tbody></table></div>
<?php $query = ['q' => $q]; include __DIR__ . '/../../partials/pagination.php'; ?>
