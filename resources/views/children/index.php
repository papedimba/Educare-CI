<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Liste des enfants</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <form class="d-flex flex-wrap gap-2" method="get" action="/children">
    <input class="form-control search-narrow" type="search" name="q" value="<?= e($q) ?>" placeholder="Nom, prénom ou matricule" maxlength="100" aria-label="Recherche">
    <select class="form-select w-auto" name="status" aria-label="Statut">
      <option value="">Tous les statuts</option>
      <?php foreach ($statuses as $code => $label): ?><option value="<?= e($code) ?>"<?= $status === $code ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-outline-secondary" type="submit">Filtrer</button>
  </form>
  <div class="ms-auto d-flex gap-2">
    <a class="btn btn-outline-secondary" href="/children/transfers">Transferts</a>
    <?php if ($v->can('children.create')): ?><a class="btn btn-ec" href="/children/new">Nouvelle préinscription</a><?php endif; ?>
  </div>
</div>
<div class="table-responsive"><table class="table table-hover align-middle mb-0">
  <thead><tr><th>Matricule</th><th>Nom</th><th>Naissance</th><th>Antenne</th><th>Statut</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?>
    <tr><td class="text-nowrap"><?= e($c['matricule']) ?></td><td><?= e($c['last_name'] . ' ' . $c['first_name']) ?></td>
      <td><?= e(fr_day($c['birth_date'])) ?></td><td><?= e($c['antenne_name']) ?></td>
      <td><span class="badge text-bg-secondary"><?= e($statuses[$c['status']] ?? $c['status']) ?></span></td>
      <td class="text-end no-print"><a class="btn btn-sm btn-outline-secondary" href="/children/<?= e($c['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun enfant.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="small text-muted mt-2"><?= e($total) ?> dossier(s)</p>
<?php $query = ['q' => $q, 'status' => $status]; include __DIR__ . '/../partials/pagination.php'; ?>
<p class="print-only small"><strong>Document confidentiel</strong> — données sensibles, à ne pas diffuser. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
