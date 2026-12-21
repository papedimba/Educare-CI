<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Séance de suivi</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<a class="btn btn-link ps-0 no-print" href="/care/sessions">← Planning</a>
<div class="card mb-3"><div class="card-body">
  <p class="mb-1"><strong><?= e($specialties[$s['specialty']] ?? $s['specialty']) ?></strong> — <?= e($s['kind'] === 'COLLECTIVE' ? 'collective' : 'individuelle') ?> — <span class="badge text-bg-primary"><?= e($s['status']) ?></span></p>
  <p class="mb-1"><?= e(fr_dt($s['starts_at'])) ?> → <?= e(fr_hm($s['ends_at'])) ?> · <?= e($s['antenne_name']) ?> · <?= e($s['room_name'] ?? 'sans salle') ?> · <?= e($s['therapist']) ?></p>
</div></div>
<?php if ($s['status'] === 'PLANIFIEE' && $canAct && $s['starts_at'] <= $now): ?>
<form method="post" action="/care/sessions/<?= e($s['uuid']) ?>/complete" class="mb-3 no-print"><?= $v->csrfField() ?>
  <h2 class="h6">Clôturer la séance : présences</h2>
  <?php foreach ($s['participants'] as $p): ?>
    <div class="d-flex gap-2 align-items-center mb-1"><span class="flex-grow-1"><?= e($p['last_name'] . ' ' . $p['first_name']) ?></span>
      <select class="form-select w-auto" name="attendance[<?= e($p['uuid']) ?>]" required aria-label="Présence"><option value="PRESENT">Présent</option><option value="ABSENT">Absent</option><option value="EXCUSE">Excusé</option></select></div>
  <?php endforeach; ?>
  <button class="btn btn-ec mt-2" type="submit">Clôturer</button>
</form>
<?php else: ?>
<ul class="list-group mb-3"><?php foreach ($s['participants'] as $p): ?>
  <li class="list-group-item d-flex flex-wrap gap-2 align-items-center"><span><?= e($p['last_name'] . ' ' . $p['first_name']) ?></span><span class="badge text-bg-light"><?= e($p['attendance'] ?? 'à renseigner') ?></span>
    <?php if ($s['status'] === 'REALISEE' && $isTherapist): ?><a class="btn btn-sm btn-outline-secondary ms-auto no-print" href="/care/children/<?= e($p['uuid']) ?>/records/new?kind=SEANCE&amp;session=<?= e($s['uuid']) ?>">Rédiger le compte rendu</a><?php endif; ?></li>
<?php endforeach; ?></ul>
<?php endif; ?>
<?php if ($s['status'] === 'PLANIFIEE' && $canAct): ?>
<form method="post" action="/care/sessions/<?= e($s['uuid']) ?>/cancel" data-confirm="Annuler cette séance ?" class="no-print"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Annuler la séance</button></form>
<?php endif; ?>
<p class="print-only small"><strong>Document confidentiel</strong> — données sensibles, à ne pas diffuser. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
