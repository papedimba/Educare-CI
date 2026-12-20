<?php /** @var App\Core\View $v */ ?>
<p class="text-muted small">Rapports destinés aux familles : rédigés par un éducateur, relus par une autre personne habilitée, puis publiés par un acte motivé. Vous ne voyez ici que vos brouillons et les rapports soumis ou validés.</p>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Enfant</th><th>Période</th><th>Auteur</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $x): ?>
    <tr><td><?= e($x['matricule'] . ' · ' . $x['last_name'] . ' ' . $x['first_name']) ?></td><td><?= e($x['period_start'] . ' → ' . $x['period_end']) ?></td><td><?= e($x['author']) ?></td>
      <td><span class="badge text-bg-<?= $x['status'] === 'VALIDE' ? 'success' : ($x['status'] === 'SOUMIS' ? 'warning' : 'secondary') ?>"><?= e($statuses[$x['status']] ?? $x['status']) ?></span><?= $x['published_at'] !== null ? ' <span class="badge text-bg-info">Publié aux parents</span>' : '' ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/boarding/reports/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="5" class="text-center text-muted">Aucun rapport.</td></tr><?php endif; ?>
</tbody></table></div>
