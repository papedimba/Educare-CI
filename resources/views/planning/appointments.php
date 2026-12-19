<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <form class="d-flex flex-wrap gap-2" method="get" action="/planning/appointments"><input class="form-control w-auto" type="date" name="from" value="<?= e($from) ?>" aria-label="Du"><input class="form-control w-auto" type="date" name="to" value="<?= e($to) ?>" aria-label="Au"><button class="btn btn-outline-secondary" type="submit">Afficher</button></form>
  <?php if ($canCreate): ?><a class="btn btn-ec ms-auto" href="/planning/appointments/new">Nouveau rendez-vous</a><?php endif; ?>
</div>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Début</th><th>Fin</th><th>Type</th><th>Salle</th><th>Enfant</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td class="text-nowrap"><?= e(App\Core\Time::local($a['starts_at'])) ?></td><td><?= e(substr(App\Core\Time::local($a['ends_at']), 11)) ?></td><td><?= e($kinds[$a['kind']] ?? $a['kind']) ?></td>
      <td><?= e($a['room_name'] ?? '—') ?></td><td><?= e($a['matricule'] ?? '—') ?></td>
      <td><span class="badge text-bg-<?= ['CONFIRME' => 'primary', 'DEMANDE' => 'warning', 'REALISE' => 'success', 'ANNULE' => 'secondary'][$a['status']] ?? 'light' ?>"><?= e($a['status']) ?></span></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/planning/appointments/<?= e($a['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted">Aucun rendez-vous sur la période.</td></tr><?php endif; ?>
</tbody></table></div>
