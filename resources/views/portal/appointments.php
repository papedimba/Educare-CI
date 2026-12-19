<table class="table table-sm"><thead><tr><th>Quand</th><th>Type</th><th>Statut</th></tr></thead><tbody>
<?php $kinds = ['REUNION_PARENTS' => 'Réunion avec les parents', 'BILAN' => 'Bilan']; $st = ['DEMANDE' => 'En attente de confirmation', 'CONFIRME' => 'Confirmé', 'REALISE' => 'Réalisé'];
foreach ($rows as $a): ?>
<tr><td><?= e(App\Core\Time::local($a['starts_at'])) ?></td><td><?= e($kinds[$a['kind']] ?? $a['kind']) ?></td><td><?= e($st[$a['status']] ?? $a['status']) ?></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="3" class="text-muted">Aucun rendez-vous.</td></tr><?php endif; ?>
</tbody></table>
<?php if ($link['perms']['portal.appointments.request']): ?><a class="btn btn-sm btn-primary" href="/portal/children/<?= e($link['uuid']) ?>/requests">Demander un rendez-vous</a><?php endif; ?>
