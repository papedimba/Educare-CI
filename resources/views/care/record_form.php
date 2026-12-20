<?php $f = static fn (string $k): string => (string) ($rec[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<p class="text-muted"><?= e($ch['matricule'] . ' — ' . $ch['last_name'] . ' ' . $ch['first_name']) ?></p>
<?php if ($kind === 'EVALUATION' && $isNew && $templates !== []): ?>
<form method="get" action="<?= e($action) ?>/new" class="row g-2 mb-3 col-lg-8 no-print"><input type="hidden" name="kind" value="EVALUATION">
  <div class="col-md-8"><label class="form-label small" for="template_f">Grille d'évaluation (facultatif)</label><select class="form-select" id="template_f" name="template"><option value="">— Évaluation libre —</option><?php foreach ($templates as $t): ?><option value="<?= e($t['uuid']) ?>"<?= $tpl && $tpl['uuid'] === $t['uuid'] ? ' selected' : '' ?>><?= e($t['name'] . ' (v' . $t['version'] . ')') ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4 d-flex align-items-end"><button class="btn btn-outline-secondary" type="submit">Charger la grille</button></div></form>
<?php endif; ?>
<form method="post" action="<?= e($action) ?>" class="col-lg-8"><?= $v->csrfField() ?>
  <input type="hidden" name="kind" value="<?= e($kind) ?>">
  <?php if ($tpl): ?><input type="hidden" name="template" value="<?= e($tpl['uuid']) ?>"><?php endif; ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <div class="mb-3"><label class="form-label" for="title">Titre</label><input class="form-control<?= $inv('title') ?>" id="title" name="title" value="<?= e($f('title')) ?>" required maxlength="150">
    <div class="form-text">Le titre est chiffré comme le reste du contenu.</div></div>
  <?php if ($isNew): ?><div class="mb-3"><label class="form-label" for="occurred_at">Date et heure des faits</label><input class="form-control<?= $inv('occurred_at') ?>" type="datetime-local" id="occurred_at" name="occurred_at" value="<?= e($f('occurred_at')) ?>"></div>
  <?php else: ?><input type="hidden" name="occurred_at" value="<?= e($f('occurred_at')) ?>"><?php endif; ?>
  <?php if ($kind === 'EVALUATION' && !$tpl): ?><div class="mb-3"><label class="form-label" for="instrument">Outil / grille utilisé(e)</label><input class="form-control" id="instrument" name="instrument" value="<?= e($f('instrument')) ?>" maxlength="150"></div><?php endif; ?>
  <?php if ($tpl): $ans = (array) ($rec['answers'] ?? []); ?>
    <h2 class="h6"><?= e($tpl['name']) ?> — v<?= e($tpl['version']) ?></h2>
    <?php foreach ($tpl['items'] as $it): $val = (string) ($ans[$it['id']] ?? ''); ?>
      <div class="mb-3"><label class="form-label" for="a_<?= e($it['id']) ?>"><?= e($it['label']) ?></label>
      <?php if ($it['type'] === 'scale'): ?><input class="form-control w-auto" type="number" min="<?= e($it['min']) ?>" max="<?= e($it['max']) ?>" id="a_<?= e($it['id']) ?>" name="answers[<?= e($it['id']) ?>]" value="<?= e($val) ?>">
      <?php elseif ($it['type'] === 'choice'): ?><select class="form-select" id="a_<?= e($it['id']) ?>" name="answers[<?= e($it['id']) ?>]"><option value="">—</option><?php foreach ($it['options'] as $o): ?><option<?= $val === $o ? ' selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
      <?php else: ?><textarea class="form-control" id="a_<?= e($it['id']) ?>" name="answers[<?= e($it['id']) ?>]" rows="2" maxlength="1000"><?= e($val) ?></textarea><?php endif; ?></div>
    <?php endforeach; ?>
  <?php endif; ?>
  <?php if ($kind === 'BILAN'): ?><div class="row g-3 mb-3"><div class="col-md-6"><label class="form-label" for="period_start">Période couverte : du</label><input class="form-control<?= $inv('period_start') ?>" type="date" id="period_start" name="period_start" value="<?= e($f('period_start')) ?>"></div>
    <div class="col-md-6"><label class="form-label" for="period_end">au</label><input class="form-control<?= $inv('period_end') ?>" type="date" id="period_end" name="period_end" value="<?= e($f('period_end')) ?>"></div></div><?php endif; ?>
  <?php if ($kind === 'SEANCE'): ?><div class="mb-3"><label class="form-label" for="session">Séance concernée</label><select class="form-select<?= $inv('session') ?>" id="session" name="session" required>
    <option value="">—</option><?php foreach ($sessions as $s): ?><option value="<?= e($s['uuid']) ?>"<?= $f('session') === $s['uuid'] ? ' selected' : '' ?>><?= e(App\Core\Time::local($s['starts_at']) . ' — ' . $s['specialty']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
  <?php if ($kind === 'ABC'): ?>
    <?php foreach ($abc as $k => $label): ?><div class="mb-3"><label class="form-label" for="<?= e($k) ?>"><?= e($label) ?></label><textarea class="form-control<?= $inv($k) ?>" id="<?= e($k) ?>" name="<?= e($k) ?>" rows="3" required maxlength="2000"><?= e($f($k)) ?></textarea></div><?php endforeach; ?>
    <div class="row g-3 mb-3"><div class="col-md-4"><label class="form-label" for="intensity">Intensité (1-5)</label><input class="form-control" type="number" min="1" max="5" id="intensity" name="intensity" value="<?= e($f('intensity') ?: '1') ?>"></div>
      <div class="col-md-4"><label class="form-label" for="duration_seconds">Durée (secondes)</label><input class="form-control" type="number" min="0" id="duration_seconds" name="duration_seconds" value="<?= e($f('duration_seconds') ?: '0') ?>"></div>
      <div class="col-md-4"><label class="form-label" for="context">Contexte</label><input class="form-control" id="context" name="context" maxlength="255" value="<?= e($f('context')) ?>"></div></div>
  <?php endif; ?>
  <?php if ($kind === 'SEANCE'): foreach ($seanceFields as $k => $label): ?><div class="mb-3"><label class="form-label" for="<?= e($k) ?>"><?= e($label) ?></label><textarea class="form-control<?= $inv($k) ?>" id="<?= e($k) ?>" name="<?= e($k) ?>" rows="2" maxlength="3000"><?= e($f($k)) ?></textarea></div><?php endforeach; endif; ?>
  <div class="mb-3"><label class="form-label" for="text"><?= $kind === 'ABC' || $tpl ? 'Commentaire (facultatif)' : ($kind === 'SEANCE' ? 'Observations' : 'Contenu') ?></label><textarea class="form-control<?= $inv('text') ?>" id="text" name="text" rows="8" <?= $kind === 'ABC' || $tpl ? '' : 'required' ?> maxlength="20000"><?= e($f('text')) ?></textarea>
    <div class="form-text">Décrivez les faits observés. Aucun diagnostic automatique : toute interprétation relève du professionnel.</div></div>
  <?php if ($kind !== 'MEDICAL'): ?><div class="mb-3"><label class="form-label" for="visibility">Visibilité</label><select class="form-select" id="visibility" name="visibility">
    <option value="TEAM"<?= $f('visibility') !== 'PRIVATE' ? ' selected' : '' ?>>Équipe de suivi</option><option value="PRIVATE"<?= $f('visibility') === 'PRIVATE' ? ' selected' : '' ?>>Note privée (moi seul)</option></select>
    <div class="form-text">Le partage aux parents est un acte distinct, possible après validation.</div></div>
  <?php else: ?><input type="hidden" name="visibility" value="TEAM"><?php endif; ?>
  <?php if ($isNew && $kind !== 'SEANCE'): ?><div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="validate_now" name="validate_now" value="1"><label class="form-check-label" for="validate_now">Valider immédiatement (irréversible : addendum seulement ensuite)</label></div><?php endif; ?>
  <button class="btn btn-ec" type="submit">Enregistrer</button> <a class="btn btn-link" href="/care/children/<?= e($ch['uuid']) ?>">Annuler</a>
</form>
