<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Rendez-vous — du <?= e(fr_day($from)) ?> au <?= e(fr_day($to)) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <form class="d-flex flex-wrap gap-2" method="get" action="/planning/appointments"><input class="form-control w-auto" type="date" name="from" value="<?= e($from) ?>" aria-label="Du"><input class="form-control w-auto" type="date" name="to" value="<?= e($to) ?>" aria-label="Au"><button class="btn btn-outline-secondary" type="submit">Afficher</button></form>
  <?php if ($canCreate): ?><a class="btn btn-ec ms-auto" href="/planning/appointments/new">Nouveau rendez-vous</a><?php endif; ?>
</div>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Début</th><th>Fin</th><th>Type</th><th>Salle</th><th>Enfant</th><th>État</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($rows as $a): ?>
    <tr><td class="text-nowrap"><?= e(fr_dt($a['starts_at'])) ?></td><td><?= e(fr_hm($a['ends_at'])) ?></td><td><?= e($kinds[$a['kind']] ?? $a['kind']) ?></td>
      <td><?= e($a['room_name'] ?? '—') ?></td><td><?= e($a['matricule'] ?? '—') ?></td>
      <td><span class="badge text-bg-<?= ['CONFIRME' => 'primary', 'DEMANDE' => 'warning', 'REALISE' => 'success', 'ANNULE' => 'secondary'][$a['status']] ?? 'light' ?>"><?= e($a['status']) ?></span></td>
      <td class="text-end no-print"><a class="btn btn-sm btn-outline-secondary" href="/planning/appointments/<?= e($a['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted">Aucun rendez-vous sur la période.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
