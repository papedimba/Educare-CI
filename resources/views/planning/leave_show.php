<a class="btn btn-link ps-0 no-print" href="/planning/leaves">← Congés</a>
<div class="card mb-3"><div class="card-body">
  <p class="mb-1"><strong><?= e($l['display_name']) ?></strong> — <?= e($kinds[$l['kind']] ?? $l['kind']) ?> — <span class="badge text-bg-primary"><?= e($statuses[$l['status']] ?? $l['status']) ?></span></p>
  <p class="mb-0"><?= e(fr_day($l['from_date'])) ?> → <?= e(fr_day($l['to_date'])) ?></p>
</div></div>
<?php if ($canManage || $own): ?>
<h2 class="h6">Séances planifiées touchées (<?= count($l['impacted']) ?>)</h2>
<ul class="list-group mb-3"><?php foreach ($l['impacted'] as $s): ?>
  <li class="list-group-item d-flex flex-wrap gap-2 align-items-center"><span><?= e(fr_dt($s['starts_at'])) ?> — <?= e($specialties[$s['specialty']] ?? $s['specialty']) ?></span>
    <?php if ($canManage && $replacers !== []): ?>
    <form method="post" action="/care/sessions/<?= e($s['uuid']) ?>/replace" class="d-flex gap-2 ms-auto"><?= $v->csrfField() ?>
      <select class="form-select form-select-sm w-auto" name="therapist" required aria-label="Remplaçant"><?php foreach ($replacers as $t): ?><option value="<?= e($t['uuid']) ?>"><?= e($t['display_name']) ?></option><?php endforeach; ?></select>
      <input class="form-control form-control-sm w-auto" name="reason" value="Absence du titulaire" maxlength="255" required aria-label="Motif">
      <button class="btn btn-sm btn-outline-primary" type="submit">Remplacer</button></form><?php endif; ?></li>
<?php endforeach; ?><?php if ($l['impacted'] === []): ?><li class="list-group-item text-muted">Aucune séance planifiée sur cette période.</li><?php endif; ?></ul>
<?php endif; ?>
<?php if ($canDecide): ?>
<form method="post" action="/planning/leaves/<?= e($l['uuid']) ?>/approve" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Approuver</button></form>
<form method="post" action="/planning/leaves/<?= e($l['uuid']) ?>/refuse" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Refuser</button></form>
<?php endif; ?>
