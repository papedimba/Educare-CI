<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Matricule</th><th>Enfant</th><th>À faire</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td><?= e($r['matricule']) ?></td><td><?= e($r['name']) ?></td>
      <td><?php foreach ($r['flags'] as $f): ?><span class="badge text-bg-<?= $r['urgency'] <= 1 ? 'danger' : 'warning' ?> me-1"><?= e($f) ?></span><?php endforeach; ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/care/children/<?= e($r['uuid']) ?>">Dossier</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="4" class="text-center text-muted">Aucune échéance à signaler.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="small text-muted">Rappels fondés sur la revue du PPA (30 jours) et l'ancienneté du dernier bilan validé (180 jours). Aucune interprétation clinique automatique.</p>
