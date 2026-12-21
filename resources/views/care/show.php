<?php $base = '/care/children/' . $ch['uuid']; ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-link ps-0" href="/care/children">← Mes enfants</a>
  <?php if ($mode !== 'team'): ?><span class="badge text-bg-warning align-self-center"><?= $mode === 'supervise' ? 'Supervision — lecture seule' : 'Accès exceptionnel — lecture seule' ?></span><?php endif; ?>
  <a class="btn btn-outline-secondary ms-auto" href="<?= e($base) ?>/timeline">Chronologie</a>
  <a class="btn btn-outline-secondary" href="<?= e($base) ?>/summary">Synthèse</a>
  <a class="btn btn-outline-secondary" href="<?= e($base) ?>/ppa">PPA</a>
</div>
<div class="row g-3">
  <div class="col-lg-6"><div class="card"><div class="card-body">
    <h2 class="h6">Identité</h2>
    <p class="mb-0"><?= e($ch['matricule']) ?> — <?= e($ch['last_name'] . ' ' . $ch['first_name']) ?> — né(e) le <?= e(fr_day($ch['birth_date'])) ?></p>
    <?php if ($activePpa): ?><p class="small text-muted mb-0 mt-2">PPA v<?= e($activePpa['version']) ?> actif, revue le <?= e(fr_day($activePpa['review_date'])) ?></p><?php endif; ?>
  </div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-body">
    <h2 class="h6">Équipe de prise en charge</h2>
    <ul class="list-unstyled small mb-2">
      <?php foreach ($team as $m): ?>
        <li class="<?= $m['valid_to'] !== null ? 'text-muted' : '' ?>"><?= e($m['display_name']) ?> — <?= e($teamRoles[$m['role_in_care']] ?? $m['role_in_care']) ?><?= $m['valid_to'] !== null ? ' (clos : ' . e($m['end_reason']) . ')' : '' ?>
          <?php if ($manage && $m['valid_to'] === null): ?>
          <form method="post" action="<?= e($base) ?>/team/<?= e($m['uuid']) ?>/end" class="d-inline-flex gap-1 no-print" data-confirm="Retirer ce professionnel de l'équipe ?"><?= $v->csrfField() ?>
            <input class="form-control form-control-sm" name="reason" placeholder="Motif" required maxlength="255" aria-label="Motif"><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button></form>
          <?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <?php if ($manage): ?>
    <form method="post" action="<?= e($base) ?>/team" class="row g-2 no-print"><?= $v->csrfField() ?>
      <div class="col-6"><select class="form-select form-select-sm" name="user" required aria-label="Professionnel"><option value="">— Professionnel —</option><?php foreach ($candidates as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['display_name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-4"><select class="form-select form-select-sm" name="role" aria-label="Rôle"><?php foreach ($teamRoles as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-2"><button class="btn btn-sm btn-ec" type="submit">Ajouter</button></div>
    </form>
    <?php endif; ?>
  </div></div></div>

  <div class="col-12"><div class="card"><div class="card-body">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><h2 class="h6 mb-0">Dossier de suivi</h2>
      <?php foreach ($writable as $k): ?><a class="btn btn-sm btn-outline-secondary no-print" href="<?= e($base) ?>/records/new?kind=<?= e($k) ?>">+ <?= e($kinds[$k]) ?></a><?php endforeach; ?></div>
    <div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Date</th><th>Type</th><th>Titre</th><th>Auteur</th><th>État</th><th></th></tr></thead><tbody>
      <?php foreach ($records as $rec): ?>
        <tr><td class="text-nowrap"><?= e(fr_dt($rec['occurred_at'])) ?></td><td><?= e($kinds[$rec['kind']] ?? $rec['kind']) ?></td><td><?= e($rec['title']) ?></td><td><?= e($rec['author']) ?></td>
          <td><span class="badge text-bg-<?= $rec['status'] === 'VALIDE' ? 'success' : 'secondary' ?>"><?= $rec['status'] === 'VALIDE' ? 'Validé' : 'Brouillon' ?></span>
            <span class="badge text-bg-light"><?= e($visibilities[$rec['visibility']] ?? $rec['visibility']) ?></span></td>
          <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e($base) ?>/records/<?= e($rec['uuid']) ?>">Ouvrir</a></td></tr>
      <?php endforeach; ?>
      <?php if ($records === []): ?><tr><td colspan="6" class="text-muted text-center">Aucun écrit visible pour vous.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div></div></div>

  <?php if ($canMedical || $canMedicalWrite): ?>
  <div class="col-12"><div class="card border-danger"><div class="card-body">
    <h2 class="h6">Données médicales <span class="badge text-bg-danger">accès motivé et journalisé</span></h2>
    <?php if ($canMedical): ?>
    <form method="post" action="<?= e($base) ?>/medical" class="d-flex flex-wrap gap-2 no-print"><?= $v->csrfField() ?>
      <input class="form-control w-auto flex-grow-1" name="purpose" placeholder="Motif de la consultation" required minlength="5" maxlength="255" aria-label="Motif">
      <button class="btn btn-outline-danger" type="submit">Consulter</button></form>
    <?php endif; ?>
    <?php if ($canMedicalWrite): ?><a class="btn btn-sm btn-outline-secondary mt-2 no-print" href="<?= e($base) ?>/records/new?kind=MEDICAL">+ Saisir une donnée médicale</a><?php endif; ?>
  </div></div></div>
  <?php endif; ?>
</div>
