<?php /** @var App\Core\View $v */ ?>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($co['name']) ?></strong> · <?= e($co['antenne_name']) ?> · <span class="badge text-bg-secondary"><?= e($cohortLabels[$co['status']] ?? $co['status']) ?></span></div>
  <div class="small text-muted"><?= e(fr_day($co['start_date']) . ' → ' . fr_day($co['end_date'])) ?> · capacité <?= e((string) $co['capacity']) ?><?= $co['fee'] !== null ? ' · frais ' . e(App\Core\Money::format((int) $co['fee'])) : '' ?></div>
  <?php if ($canManage && in_array($co['status'], ['PLANIFIEE', 'EN_COURS'], true)): ?>
    <form method="post" action="/aesh/cohorts/<?= e($co['uuid']) ?>/status" class="d-flex gap-2 mt-2 no-print"><?= $v->csrfField() ?>
      <?php if ($co['status'] === 'PLANIFIEE'): ?><button class="btn btn-sm btn-outline-primary" name="status" value="EN_COURS" type="submit">Démarrer</button><?php else: ?><button class="btn btn-sm btn-outline-primary" name="status" value="TERMINEE" type="submit">Terminer</button><?php endif; ?>
      <button class="btn btn-sm btn-outline-danger" name="status" value="ANNULEE" type="submit">Annuler la vague</button></form>
  <?php endif; ?>
</div></div>

<h2 class="h5">Apprenants et candidatures</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nom</th><th>Statut</th><th>Résultat</th><th>Paiement</th><th></th></tr></thead><tbody>
  <?php foreach ($enrollments as $x): ?>
    <tr><td><?= e($x['last_name'] . ' ' . $x['first_name']) ?></td><td><?= e($enrLabels[$x['status']] ?? $x['status']) ?></td>
      <td><?= $x['result'] === null ? '—' : e(($x['result'] === 'REUSSI' ? 'Réussi' : 'Ajourné') . ' (' . number_format((int) $x['result_average'] / 100, 2, ',', '') . '/20)' . ($x['result_validated_at'] === null ? ' · à valider' : '')) ?></td>
      <td><?= $x['invoice_id'] === null ? '—' : e(App\Core\Money::format((int) $x['paid_total']) . ' / ' . App\Core\Money::format((int) $x['total']) . ' (' . $x['invoice_status'] . ')') ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/aesh/enrollments/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($enrollments === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune candidature.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage && !in_array($co['status'], ['TERMINEE', 'ANNULEE'], true)): ?>
<form method="post" action="/aesh/cohorts/<?= e($co['uuid']) ?>/applications" class="d-flex flex-wrap gap-2 mb-4 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto" name="candidate" aria-label="Candidat" required><option value="">Candidat…</option><?php foreach ($candidates as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-ec" type="submit">Ajouter la candidature</button><a class="btn btn-outline-secondary" href="/aesh/candidates">Nouveau candidat</a></form>
<?php endif; ?>

<h2 class="h5">Cours</h2>
<ul><?php foreach ($courses as $c): ?><li><?= e($c['title'] . ' · ' . $c['hours'] . ' h' . ($c['trainer'] ? ' · ' . $c['trainer'] : '')) ?></li><?php endforeach; ?><?= $courses === [] ? '<li class="text-muted">Aucun cours.</li>' : '' ?></ul>
<?php if ($canManage && !in_array($co['status'], ['TERMINEE', 'ANNULEE'], true)): ?>
<form method="post" action="/aesh/cohorts/<?= e($co['uuid']) ?>/courses" class="row g-2 mb-4 no-print"><?= $v->csrfField() ?>
  <div class="col-md-5"><input class="form-control" name="title" placeholder="Intitulé" aria-label="Intitulé du cours" maxlength="150" required></div>
  <div class="col-md-2"><input class="form-control" type="number" name="hours" min="1" max="500" placeholder="Heures" aria-label="Volume horaire" required></div>
  <div class="col-md-3"><select class="form-select" name="trainer" aria-label="Formateur"><option value="">Formateur…</option><?php foreach ($trainers as $t): ?><option value="<?= e($t['uuid']) ?>"><?= e($t['display_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary w-100" type="submit">Ajouter</button></div></form>
<?php endif; ?>

<h2 class="h5">Emploi du temps et présences</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date</th><th>Horaire</th><th>Cours</th><th>Salle</th><th>Appel</th><th></th></tr></thead><tbody>
  <?php foreach ($sessions as $s): ?>
    <tr<?= $s['status'] === 'ANNULEE' ? ' class="text-muted text-decoration-line-through"' : '' ?>><td><?= e(fr_day($s['session_date'])) ?></td><td><?= e(substr((string) $s['start_time'], 0, 5) . '–' . substr((string) $s['end_time'], 0, 5)) ?></td><td><?= e((string) ($s['course'] ?? '—')) ?></td><td><?= e((string) ($s['room'] ?? '—')) ?></td><td><?= e($s['recorded'] > 0 ? 'fait' : '—') ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/aesh/sessions/<?= e($s['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($sessions === []): ?><tr><td colspan="6" class="text-center text-muted">Aucune séance.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage && !in_array($co['status'], ['TERMINEE', 'ANNULEE'], true)): ?>
<form method="post" action="/aesh/cohorts/<?= e($co['uuid']) ?>/sessions" class="row g-2 mb-4 no-print"><?= $v->csrfField() ?>
  <div class="col-md-2"><input class="form-control" type="date" name="session_date" aria-label="Date" required></div>
  <div class="col-md-2"><input class="form-control" type="time" name="start_time" aria-label="Début" required></div>
  <div class="col-md-2"><input class="form-control" type="time" name="end_time" aria-label="Fin" required></div>
  <div class="col-md-3"><select class="form-select" name="course" aria-label="Cours"><option value="">Cours…</option><?php foreach ($courses as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><input class="form-control" name="room" placeholder="Salle" aria-label="Salle" maxlength="80"></div>
  <div class="col-md-1"><button class="btn btn-outline-secondary w-100" type="submit">+</button></div></form>
<?php endif; ?>

<h2 class="h5">Évaluations</h2>
<ul><?php foreach ($assessments as $a): ?><li><a href="/aesh/assessments/<?= e($a['uuid']) ?>"><?= e($a['title']) ?></a> · <?= e(($kinds[$a['kind']] ?? $a['kind']) . ' · ' . fr_day($a['assess_date']) . ' · /' . $a['max_score'] . ' · coef. ' . $a['weight'] . ' · ' . $a['graded'] . ' note(s)') ?></li><?php endforeach; ?><?= $assessments === [] ? '<li class="text-muted">Aucune évaluation.</li>' : '' ?></ul>
<?php if ($canTeach && !in_array($co['status'], ['TERMINEE', 'ANNULEE'], true)): ?>
<form method="post" action="/aesh/cohorts/<?= e($co['uuid']) ?>/assessments" class="row g-2 mb-4 no-print"><?= $v->csrfField() ?>
  <div class="col-md-3"><input class="form-control" name="title" placeholder="Intitulé" aria-label="Intitulé" maxlength="150" required></div>
  <div class="col-md-2"><select class="form-select" name="kind" aria-label="Type"><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><input class="form-control" type="date" name="assess_date" aria-label="Date" required></div>
  <div class="col-md-1"><input class="form-control" type="number" name="max_score" min="1" max="100" value="20" aria-label="Barème" required></div>
  <div class="col-md-1"><input class="form-control" type="number" name="weight" min="1" max="10" value="1" aria-label="Coefficient" required></div>
  <div class="col-md-2"><select class="form-select" name="course" aria-label="Cours"><option value="">Cours…</option><?php foreach ($courses as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['title']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-1"><button class="btn btn-outline-secondary w-100" type="submit">+</button></div></form>
<?php endif; ?>

<h2 class="h5">Supports pédagogiques</h2>
<ul><?php foreach ($materials as $m): ?><li><a href="<?= e($m['url']) ?>" rel="noopener noreferrer" target="_blank"><?= e($m['title']) ?></a></li><?php endforeach; ?><?= $materials === [] ? '<li class="text-muted">Aucun support.</li>' : '' ?></ul>
<?php if ($canManage): ?>
<form method="post" action="/aesh/cohorts/<?= e($co['uuid']) ?>/materials" class="row g-2 no-print"><?= $v->csrfField() ?>
  <div class="col-md-4"><input class="form-control" name="title" placeholder="Titre" aria-label="Titre du support" maxlength="150" required></div>
  <div class="col-md-6"><input class="form-control" name="url" placeholder="https://…" aria-label="Lien https" maxlength="500" required></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary w-100" type="submit">Ajouter</button></div></form>
<?php endif; ?>
