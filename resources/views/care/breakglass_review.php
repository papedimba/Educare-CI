<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Date</th><th>Professionnel</th><th>Enfant</th><th>Motif</th><th>Expire</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $g): ?>
    <tr><td><?= e(App\Core\Time::local($g['granted_at'])) ?></td><td><?= e($g['user_name']) ?></td><td><?= e($g['matricule'] . ' ' . $g['last_name']) ?></td><td><?= e($g['reason']) ?></td><td><?= e(App\Core\Time::local($g['expires_at'])) ?></td>
      <td><?php if ($g['reviewed_at'] === null): ?><form method="post" action="/care/breakglass/<?= e($g['uuid']) ?>/review"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Marquer relu</button></form><?php else: ?><span class="badge text-bg-success">Relu</span><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun accès exceptionnel.</td></tr><?php endif; ?>
</tbody></table></div>
