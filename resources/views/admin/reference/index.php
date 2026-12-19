<ul class="nav nav-pills mb-3 no-print">
  <?php foreach ($tabs as $k => $t): ?><li class="nav-item"><a class="nav-link<?= $k === $entity ? ' active' : '' ?>" href="/admin/ref/<?= e($k) ?>"><?= e($t['title']) ?></a></li><?php endforeach; ?>
</ul>
<?php if ($v->can('admin.reference.create')): ?><p><a class="btn btn-ec" href="/admin/ref/<?= e($entity) ?>/new">Ajouter</a></p><?php endif; ?>
<div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><?php foreach ($d['list'] as $label): ?><th><?= e($label) ?></th><?php endforeach; ?><th></th></tr></thead><tbody>
  <?php foreach ($rows as $row): ?>
    <tr><?php foreach ($d['list'] as $col => $label): $val = $row[$col] ?? ''; ?>
      <td><?= in_array($col, ['is_active', 'is_current'], true) ? ($val ? 'Oui' : 'Non') : e($val) ?></td><?php endforeach; ?>
      <td class="text-end"><?php if ($v->can('admin.reference.update')): ?><a class="btn btn-sm btn-outline-secondary" href="/admin/ref/<?= e($entity) ?>/<?= e($row['uuid']) ?>">Modifier</a><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="<?= count($d['list']) + 1 ?>" class="text-center text-muted">Aucun élément.</td></tr><?php endif; ?>
</tbody></table></div>
