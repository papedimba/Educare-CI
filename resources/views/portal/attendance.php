<table class="table table-sm"><thead><tr><th>Date</th><th>Statut</th></tr></thead><tbody>
<?php $labels = ['PRESENT' => 'Présent(e)', 'ABSENT' => 'Absent(e)', 'RETARD' => 'En retard', 'EXCUSE' => 'Absence excusée']; foreach ($rows as $a): ?>
<tr><td><?= e(date('d/m/Y', strtotime($a['att_date']))) ?></td><td><?= e($labels[$a['status']] ?? $a['status']) ?><?= $a['status'] === 'RETARD' && $a['minutes_late'] ? ' (' . (int) $a['minutes_late'] . ' min)' : '' ?></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="2" class="text-muted">Aucune présence enregistrée.</td></tr><?php endif; ?>
</tbody></table>
<p class="small text-muted">Pour justifier une absence, utilisez l'onglet « Demandes ».</p>
