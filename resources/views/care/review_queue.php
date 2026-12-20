<p class="text-muted">Comptes rendus soumis par les autres professionnels. Vous ne relisez jamais vos propres écrits.</p>
<table class="table table-sm"><thead><tr><th>Soumis le</th><th>Enfant</th><th>Type</th><th>Titre</th><th>Auteur</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $q): ?>
<tr><td class="text-nowrap"><?= e(App\Core\Time::local($q['submitted_at'])) ?></td><td><?= e($q['matricule'] . ' ' . $q['last_name'] . ' ' . $q['first_name']) ?></td><td><?= e($kinds[$q['kind']] ?? $q['kind']) ?></td><td><?= e($q['title']) ?></td><td><?= e($q['author']) ?></td>
<td><a class="btn btn-sm btn-outline-primary" href="/care/children/<?= e($q['child_uuid']) ?>/records/<?= e($q['uuid']) ?>">Relire</a></td></tr>
<?php endforeach; ?>
<?php if ($rows === []): ?><tr><td colspan="6" class="text-muted">Rien à relire.</td></tr><?php endif; ?>
</tbody></table>
