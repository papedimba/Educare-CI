<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Classe / groupe</th><th>Année</th><th>Antenne</th><th></th></tr></thead><tbody>
  <?php foreach ($groups as $g): ?><tr><td><?= e($g['name']) ?> <span class="badge text-bg-light"><?= e($g['kind']) ?></span></td><td><?= e($g['year_label']) ?></td><td><?= e($g['antenne_name']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/school/groups/<?= e($g['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
  <?php if ($groups === []): ?><tr><td colspan="4" class="text-center text-muted">Aucune classe.</td></tr><?php endif; ?>
</tbody></table></div>
