<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-sm <?= $status === 'ACTIVE' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/boarding">Admissions en cours</a>
  <a class="btn btn-sm <?= $status === 'ENDED' ? 'btn-primary' : 'btn-outline-primary' ?>" href="/boarding?status=ENDED">Sorties</a>
  <a class="btn btn-sm btn-outline-secondary" href="/boarding/nights">Appel du soir</a>
  <a class="btn btn-sm btn-outline-secondary" href="/boarding/activities">Activités</a>
  <?php if ($v->can('boarding.report') || $v->can('boarding.review')): ?><a class="btn btn-sm btn-outline-secondary" href="/boarding/reports">Rapports</a><?php endif; ?>
  <?php if ($v->can('boarding.staff')): ?><a class="btn btn-sm btn-outline-secondary" href="/boarding/staff">Personnel</a><?php endif; ?>
  <?php if ($v->can('billing.manage')): ?><a class="btn btn-sm btn-outline-secondary" href="/finance/boarding">Facturation</a><?php endif; ?>
  <?php if ($canManage): ?><a class="btn btn-ec ms-auto" href="/boarding/admit">Admettre un enfant</a><?php endif; ?>
</div>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Enfant</th><th>Antenne</th><th>Entrée</th><th><?= $status === 'ENDED' ? 'Sortie' : 'Dernière nuit saisie' ?></th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td><?= e($a['matricule'] . ' · ' . $a['last_name'] . ' ' . $a['first_name']) ?></td><td><?= e($a['antenne_name']) ?></td><td><?= e(fr_day($a['start_date'])) ?></td>
      <td><?= e($status === 'ENDED' ? fr_day($a['end_date']) : (string) (fr_day($a['last_night']) ?? '—')) ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/boarding/admissions/<?= e($a['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune admission.</td></tr><?php endif; ?>
</tbody></table></div>
