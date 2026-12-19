<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; $selChildren = (array) ($in['children'] ?? []); ?>
<form method="get" action="/care/sessions/new" class="row g-2 mb-3 no-print">
  <div class="col-md-4"><label class="form-label small" for="antenne_f">Antenne</label><select class="form-select" id="antenne_f" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $sel && $sel['uuid'] === $a['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <?php if ($manage): ?><div class="col-md-4"><label class="form-label small" for="therapist_f">Professionnel</label><select class="form-select" id="therapist_f" name="therapist"><option value="">Moi-même</option><?php foreach ($therapists as $t): ?><option value="<?= e($t['uuid']) ?>"<?= $f('therapist') === $t['uuid'] ? ' selected' : '' ?>><?= e($t['display_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <div class="col-md-4 d-flex align-items-end"><button class="btn btn-outline-secondary" type="submit">Charger les enfants et salles</button></div>
</form>
<?php if ($sel): ?>
<form method="post" action="/care/sessions" class="col-lg-8"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <input type="hidden" name="antenne" value="<?= e($sel['uuid']) ?>"><input type="hidden" name="therapist" value="<?= e($f('therapist')) ?>">
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="specialty">Spécialité</label><select class="form-select<?= $inv('specialty') ?>" id="specialty" name="specialty"><?php foreach ($specialties as $k => $l): ?><option value="<?= e($k) ?>"<?= $f('specialty') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="kind">Type</label><select class="form-select" id="kind" name="kind"><option value="INDIVIDUELLE">Individuelle</option><option value="COLLECTIVE"<?= $f('kind') === 'COLLECTIVE' ? ' selected' : '' ?>>Collective</option></select></div>
    <div class="col-md-6"><label class="form-label" for="starts_at">Début</label><input class="form-control<?= $inv('starts_at') ?>" type="datetime-local" id="starts_at" name="starts_at" value="<?= e($f('starts_at')) ?>" required></div>
    <div class="col-md-6"><label class="form-label" for="ends_at">Fin</label><input class="form-control<?= $inv('ends_at') ?>" type="datetime-local" id="ends_at" name="ends_at" value="<?= e($f('ends_at')) ?>" required></div>
    <div class="col-12"><label class="form-label" for="room">Salle</label><select class="form-select<?= $inv('room') ?>" id="room" name="room"><option value="">— Aucune —</option><?php foreach ($rooms as $r): ?><option value="<?= e($r['uuid']) ?>"<?= $f('room') === $r['uuid'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
  </div>
  <fieldset class="mt-3"><legend class="fs-6">Enfants (équipe du professionnel)</legend>
    <?php foreach ($teamChildren as $c): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="children[]" id="c_<?= e($c['uuid']) ?>" value="<?= e($c['uuid']) ?>"<?= in_array($c['uuid'], $selChildren, true) ? ' checked' : '' ?>><label class="form-check-label" for="c_<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' — ' . $c['last_name'] . ' ' . $c['first_name']) ?></label></div><?php endforeach; ?>
    <?php if ($teamChildren === []): ?><p class="text-muted small">Aucun enfant admis/inscrit dans l'équipe de ce professionnel pour cette antenne.</p><?php endif; ?>
    <?php if (isset($errors['children'])): ?><div class="text-danger small"><?= e($errors['children']) ?></div><?php endif; ?>
  </fieldset>
  <button class="btn btn-ec mt-3" type="submit">Planifier</button> <a class="btn btn-link" href="/care/sessions">Annuler</a>
</form>
<?php else: ?><p class="text-muted">Aucune antenne active dans votre périmètre.</p><?php endif; ?>
