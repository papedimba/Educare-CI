<div class="d-flex mb-3 no-print"><a class="btn btn-outline-secondary ms-auto" href="/care/due">Échéances de suivi</a></div>
<h2 class="h5">Mes enfants (équipe de suivi)</h2>
<div class="table-responsive mb-4"><table class="table table-hover align-middle">
  <thead><tr><th>Matricule</th><th>Nom</th><th>Mon rôle</th><th></th></tr></thead><tbody>
  <?php foreach ($mine as $c): ?>
    <tr><td><?= e($c['matricule']) ?></td><td><?= e($c['last_name'] . ' ' . $c['first_name']) ?></td><td><?= e($c['role_in_care']) ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/care/children/<?= e($c['uuid']) ?>">Dossier de suivi</a></td></tr>
  <?php endforeach; ?>
  <?php if ($mine === []): ?><tr><td colspan="4" class="text-center text-muted">Vous n'êtes affecté à aucun enfant.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canSupervise): ?>
<h2 class="h5">Supervision de l'antenne <span class="badge text-bg-warning">lecture journalisée</span></h2>
<form class="d-flex gap-2 mb-3" method="get" action="/care/children"><input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Nom ou matricule" maxlength="100" aria-label="Recherche"><button class="btn btn-outline-secondary" type="submit">Rechercher</button></form>
<div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Matricule</th><th>Nom</th><th>Antenne</th><th></th></tr></thead><tbody>
  <?php foreach ($all as $c): ?><tr><td><?= e($c['matricule']) ?></td><td><?= e($c['last_name'] . ' ' . $c['first_name']) ?></td><td><?= e($c['antenne_name']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/care/children/<?= e($c['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
