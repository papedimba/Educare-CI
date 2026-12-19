<div class="d-flex mb-3 no-print"><a class="btn btn-ec ms-auto" href="/care/templates/new">Nouveau modèle</a></div>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Nom</th><th>Version</th><th>Spécialité</th><th>État</th><th>Auteur</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $t): ?>
    <tr><td><?= e($t['name']) ?></td><td>v<?= e($t['version']) ?></td><td><?= e($specialties[$t['specialty']] ?? '—') ?></td>
      <td><span class="badge text-bg-<?= $t['status'] === 'ACTIF' ? 'success' : 'secondary' ?>"><?= e($t['status']) ?></span></td><td><?= e($t['author']) ?></td>
      <td class="text-end text-nowrap"><?php if ($t['status'] === 'ACTIF'): ?><a class="btn btn-sm btn-outline-secondary" href="/care/templates/<?= e($t['uuid']) ?>/edit">Modifier (nouvelle version)</a>
        <form method="post" action="/care/templates/<?= e($t['uuid']) ?>/retire" class="d-inline" data-confirm="Retirer ce modèle ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun modèle.</td></tr><?php endif; ?>
</tbody></table></div>
