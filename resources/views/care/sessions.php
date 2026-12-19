<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <form class="d-flex flex-wrap gap-2" method="get" action="/care/sessions"><input class="form-control w-auto" type="date" name="from" value="<?= e($from) ?>" aria-label="Du"><input class="form-control w-auto" type="date" name="to" value="<?= e($to) ?>" aria-label="Au"><button class="btn btn-outline-secondary" type="submit">Afficher</button></form>
  <?php if ($canSchedule): ?><a class="btn btn-ec ms-auto" href="/care/sessions/new">Planifier une séance</a><?php endif; ?>
</div>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Début</th><th>Fin</th><th>Spécialité</th><th>Professionnel</th><th>Salle</th><th>Enfant(s)</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $s): ?>
    <tr><td class="text-nowrap"><?= e(App\Core\Time::local($s['starts_at'])) ?></td><td><?= e(substr(App\Core\Time::local($s['ends_at']), 11)) ?></td><td><?= e($specialties[$s['specialty']] ?? $s['specialty']) ?></td>
      <td><?= e($s['therapist']) ?></td><td><?= e($s['room_name'] ?? '—') ?></td>
      <td><?= e(implode(', ', array_map(static fn ($p) => $p['last_name'] . ' ' . $p['first_name'], $s['participants']))) ?></td>
      <td><span class="badge text-bg-<?= ['PLANIFIEE' => 'primary', 'REALISEE' => 'success', 'ANNULEE' => 'secondary'][$s['status']] ?>"><?= e($s['status']) ?></span></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/care/sessions/<?= e($s['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="8" class="text-center text-muted">Aucune séance sur la période.</td></tr><?php endif; ?>
</tbody></table></div>
