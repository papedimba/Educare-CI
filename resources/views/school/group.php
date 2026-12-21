<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br><?= e($g['name']) ?> — emploi du temps</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; $u = '/school/groups/' . $g['uuid']; ?>
<a class="btn btn-link ps-0 no-print" href="/school/groups">← Classes</a>
<p class="text-muted"><?= e($g['antenne_name']) ?> · <?= e($g['kind']) ?></p>
<?php if ($canGrades): ?><div class="d-flex flex-wrap gap-2 mb-3 no-print"><a class="btn btn-outline-secondary" href="/school/grades?group=<?= e($g['uuid']) ?>">Notes</a><a class="btn btn-outline-secondary" href="<?= e($u) ?>/reports">Bulletins</a></div><?php endif; ?>
<h2 class="h5">Personnel affecté</h2>
<ul class="list-group mb-3"><?php foreach ($staff as $s): ?><li class="list-group-item d-flex align-items-center"><span><?= e($s['display_name']) ?></span>
  <?php if ($canManage): ?><form method="post" action="<?= e($u) ?>/staff/<?= e($s['uuid']) ?>/remove" class="ms-auto no-print" data-confirm="Retirer cette affectation ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button></form><?php endif; ?></li><?php endforeach; ?>
  <?php if ($staff === []): ?><li class="list-group-item text-muted">Personne n'est affecté à cette classe.</li><?php endif; ?></ul>
<?php if ($canManage): ?><form method="post" action="<?= e($u) ?>/staff" class="d-flex gap-2 mb-4 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto" name="staff" required aria-label="Personnel"><option value="">— Choisir —</option><?php foreach ($assignable as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['display_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-outline-primary" type="submit">Affecter</button></form><?php endif; ?>
<h2 class="h5">Emploi du temps hebdomadaire</h2>
<div class="table-responsive mb-3"><table class="table align-middle"><thead><tr><th>Jour</th><th>Horaire</th><th>Matière / activité</th><th>Intervenant</th><th>Salle</th><th class="no-print"></th></tr></thead><tbody>
<?php foreach ($slots as $s): ?><tr><td><?= e($weekdays[(int) $s['weekday']]) ?></td><td><?= e(substr($s['start_time'], 0, 5) . ' – ' . substr($s['end_time'], 0, 5)) ?></td><td><?= e($s['subject']) ?></td><td><?= e($s['staff_name'] ?? '—') ?></td><td><?= e($s['room_name'] ?? '—') ?></td>
  <td class="text-end no-print"><?php if ($canManage): ?><form method="post" action="/school/slots/<?= e($s['uuid']) ?>/delete" data-confirm="Supprimer ce créneau ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
<?php if ($slots === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun créneau.</td></tr><?php endif; ?></tbody></table></div>
<?php if ($canManage): ?>
<form method="post" action="<?= e($u) ?>/slots" class="row g-2 align-items-end no-print"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="col-12"><div class="alert alert-danger mb-0"><?= e(implode(' ', $errors)) ?></div></div><?php endif; ?>
  <div class="col-md-2"><label class="form-label small" for="weekday">Jour</label><select class="form-select" id="weekday" name="weekday"><?php foreach ($weekdays as $k => $l): ?><option value="<?= e($k) ?>"<?= $f('weekday') === (string) $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="start_time">Début</label><input class="form-control<?= $inv('start_time') ?>" type="time" id="start_time" name="start_time" value="<?= e($f('start_time')) ?>" required></div>
  <div class="col-md-2"><label class="form-label small" for="end_time">Fin</label><input class="form-control" type="time" id="end_time" name="end_time" value="<?= e($f('end_time')) ?>" required></div>
  <div class="col-md-3"><label class="form-label small" for="subject">Matière / activité</label><input class="form-control<?= $inv('subject') ?>" id="subject" name="subject" value="<?= e($f('subject')) ?>" required maxlength="80"></div>
  <div class="col-md-3"><label class="form-label small" for="staff_s">Intervenant</label><select class="form-select<?= $inv('staff') ?>" id="staff_s" name="staff"><option value="">—</option><?php foreach ($assignable as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $f('staff') === $a['uuid'] ? ' selected' : '' ?>><?= e($a['display_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small" for="room_s">Salle</label><select class="form-select<?= $inv('room') ?>" id="room_s" name="room"><option value="">—</option><?php foreach ($rooms as $rm): ?><option value="<?= e($rm['uuid']) ?>"<?= $f('room') === $rm['uuid'] ? ' selected' : '' ?>><?= e($rm['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><button class="btn btn-ec" type="submit">Ajouter le créneau</button></div>
</form><?php endif; ?>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
