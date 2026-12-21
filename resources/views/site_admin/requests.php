<?php /** @var App\Core\View $v */ ?>
<form method="get" class="d-flex gap-2 mb-3 no-print"><select class="form-select w-auto" name="status" aria-label="Statut"><option value="">Tous les statuts</option><?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><button class="btn btn-outline-secondary" type="submit">Filtrer</button></form>
<div class="table-responsive"><table class="table table-hover align-middle stack-mobile">
  <thead><tr><th>Reçue le</th><th>Type</th><th>Antenne</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?>
    <tr><td data-label="Reçue le"><?= e(fr_date((string) $x['created_at'], true)) ?></td><td data-label="Type"><?= e($kinds[$x['kind']] ?? $x['kind']) ?></td><td data-label="Antenne"><?= e($x['antenne_name']) ?></td><td data-label="Statut"><?= e($statuses[$x['status']] ?? $x['status']) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/site-admin/requests/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune demande.</td></tr><?php endif; ?>
</tbody></table></div>
