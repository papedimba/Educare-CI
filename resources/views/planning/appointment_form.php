<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; $selP = (array) ($in['participants'] ?? []); ?>
<form method="get" action="/planning/appointments/new" class="row g-2 mb-3 no-print">
  <div class="col-md-6"><label class="form-label small" for="antenne_f">Antenne</label><select class="form-select" id="antenne_f" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $sel && $sel['uuid'] === $a['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6 d-flex align-items-end"><button class="btn btn-outline-secondary" type="submit">Charger salles, enfants et personnel</button></div>
</form>
<?php if ($sel): ?>
<form method="post" action="/planning/appointments" class="col-lg-8"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <input type="hidden" name="antenne" value="<?= e($sel['uuid']) ?>">
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="kind">Type</label><select class="form-select<?= $inv('kind') ?>" id="kind" name="kind"><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"<?= $f('kind') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="room">Salle</label><select class="form-select<?= $inv('room') ?>" id="room" name="room"><option value="">— Aucune —</option><?php foreach ($rooms as $r): ?><option value="<?= e($r['uuid']) ?>"<?= $f('room') === $r['uuid'] ? ' selected' : '' ?>><?= e($r['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="starts_at">Début</label><input class="form-control<?= $inv('starts_at') ?>" type="datetime-local" id="starts_at" name="starts_at" value="<?= e($f('starts_at')) ?>" required></div>
    <div class="col-md-6"><label class="form-label" for="ends_at">Fin</label><input class="form-control<?= $inv('ends_at') ?>" type="datetime-local" id="ends_at" name="ends_at" value="<?= e($f('ends_at')) ?>" required></div>
    <div class="col-12"><label class="form-label" for="child">Enfant concerné</label><select class="form-select<?= $inv('child') ?>" id="child" name="child"><option value="">— Aucun —</option><?php foreach ($children as $c): ?><option value="<?= e($c['uuid']) ?>"<?= $f('child') === $c['uuid'] ? ' selected' : '' ?>><?= e($c['matricule'] . ' — ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label" for="note">Note (visible des seuls organisateur et participants)</label><textarea class="form-control<?= $inv('note') ?>" id="note" name="note" rows="3" maxlength="2000"><?= e($f('note')) ?></textarea></div>
  </div>
  <fieldset class="mt-3"><legend class="fs-6">Participants (vous êtes ajouté d'office)</legend>
    <?php foreach ($staff as $s): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="participants[]" id="p_<?= e($s['uuid']) ?>" value="<?= e($s['uuid']) ?>"<?= in_array($s['uuid'], $selP, true) ? ' checked' : '' ?>><label class="form-check-label" for="p_<?= e($s['uuid']) ?>"><?= e($s['display_name']) ?></label></div><?php endforeach; ?>
    <?php if (isset($errors['participants'])): ?><div class="text-danger small"><?= e($errors['participants']) ?></div><?php endif; ?>
  </fieldset>
  <button class="btn btn-ec mt-3" type="submit">Planifier</button> <a class="btn btn-link" href="/planning/appointments">Annuler</a>
</form>
<?php else: ?><p class="text-muted">Aucune antenne active dans votre périmètre.</p><?php endif; ?>
