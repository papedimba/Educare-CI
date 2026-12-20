<p><a href="/portal-admin/messages<?= $all ? '' : '?all=1' ?>"><?= $all ? 'Fils ouverts seulement' : 'Voir aussi les fils clos' ?></a></p>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Dernier message</th><th>Enfant</th><th>Parent</th><th>Service</th><th>Objet</th><th></th></tr></thead><tbody>
<?php foreach ($threads as $t): ?>
<tr><td class="text-nowrap"><?= e(App\Core\Time::local($t['last_message_at'])) ?></td><td><?= e($t['matricule'] . ' ' . $t['last_name'] . ' ' . $t['first_name']) ?></td><td><?= e($t['g_last'] . ' ' . $t['g_first']) ?></td><td><?= e($services[$t['service']] ?? $t['service']) ?></td>
<td><?= e($t['subject']) ?><?= (int) $t['unread'] > 0 ? ' <span class="badge text-bg-primary">' . (int) $t['unread'] . ' non lu(s)</span>' : '' ?><?= $t['status'] === 'CLOSED' ? ' (clos)' : '' ?></td><td><a class="btn btn-sm btn-outline-primary" href="/portal-admin/messages/<?= e($t['uuid']) ?>">Ouvrir</a></td></tr>
<?php endforeach; ?>
<?php if ($threads === []): ?><tr><td colspan="6" class="text-muted">Aucun message.</td></tr><?php endif; ?>
</tbody></table></div>
