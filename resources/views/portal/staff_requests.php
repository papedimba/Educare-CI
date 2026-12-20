<form method="get" class="mb-3"><select class="form-select form-select-sm w-auto d-inline" name="status" aria-label="Statut"><option value="">Tous les statuts</option><?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>"<?= $status === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select> <button class="btn btn-sm btn-outline-secondary" type="submit">Filtrer</button></form>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Date</th><th>Enfant</th><th>Parent</th><th>Type</th><th>Objet</th><th>Statut</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $q): ?>
<tr><td class="text-nowrap"><?= e(App\Core\Time::local($q['created_at'])) ?></td><td><?= e($q['matricule'] . ' ' . $q['last_name'] . ' ' . $q['first_name']) ?></td><td><?= e($q['g_last'] . ' ' . $q['g_first']) ?></td><td><?= e($kinds[$q['kind']] ?? $q['kind']) ?></td><td><?= e($q['subject']) ?></td><td><?= e($statuses[$q['status']] ?? $q['status']) ?></td><td><a class="btn btn-sm btn-outline-primary" href="/portal-admin/requests/<?= e($q['uuid']) ?>">Ouvrir</a></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="7" class="text-muted">Aucune demande.</td></tr><?php endif; ?>
</tbody></table></div>
