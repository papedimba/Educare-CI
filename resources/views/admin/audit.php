<form class="d-flex gap-2 mb-3 no-print" method="get" action="/admin/audit">
  <input class="form-control" name="action" aria-label="Filtrer par action" value="<?= e($action) ?>" placeholder="Filtrer par action (ex. auth., user.)" maxlength="60">
  <button class="btn btn-outline-secondary" type="submit">Filtrer</button>
</form>
<div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th>Date (UTC)</th><th>Utilisateur</th><th>Action</th><th>Objet</th><th>IP</th></tr></thead><tbody>
  <?php foreach ($rows as $l): ?>
    <tr><td class="small"><?= e(fr_dt($l['created_at'])) ?></td><td><?= e($l['display_name'] ?? '—') ?></td><td><code><?= e($l['action']) ?></code></td>
      <td class="small"><?= e(trim(($l['entity_type'] ?? '') . ' ' . ($l['entity_id'] ?? ''))) ?></td><td class="small"><?= e($l['ip'] ?? '') ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune entrée.</td></tr><?php endif; ?>
</tbody></table></div>
<?php $query = ['action' => $action]; include __DIR__ . '/../partials/pagination.php'; ?>
