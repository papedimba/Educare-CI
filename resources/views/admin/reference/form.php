<form method="post" action="<?= e($action) ?>" class="col-lg-6">
  <?= $v->csrfField() ?>
  <?php foreach ($d['fields'] as $name => $f): $val = $row[$name] ?? ''; $err = $errors[$name] ?? null; $cls = $err ? ' is-invalid' : ''; ?>
    <?php if ($f['type'] === 'bool'): ?>
      <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="<?= e($name) ?>" name="<?= e($name) ?>" value="1" <?= $val ? 'checked' : '' ?>><label class="form-check-label" for="<?= e($name) ?>"><?= e($f['label']) ?></label></div>
    <?php else: ?>
      <div class="mb-3"><label class="form-label" for="<?= e($name) ?>"><?= e($f['label']) ?></label>
      <?php if ($f['type'] === 'antenne'): ?>
        <select class="form-select<?= $cls ?>" id="<?= e($name) ?>" name="<?= e($name) ?>" required><option value="">—</option>
          <?php foreach ($antenneOptions as $o): ?><option value="<?= e($o['id']) ?>" <?= (string) $val === (string) $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select>
      <?php elseif ($f['type'] === 'school_year'): ?>
        <select class="form-select<?= $cls ?>" id="<?= e($name) ?>" name="<?= e($name) ?>" required><option value="">—</option>
          <?php foreach ($yearOptions as $o): ?><option value="<?= e($o['id']) ?>" <?= (string) $val === (string) $o['id'] ? 'selected' : '' ?>><?= e($o['label']) ?></option><?php endforeach; ?></select>
      <?php elseif ($f['type'] === 'select'): ?>
        <select class="form-select<?= $cls ?>" id="<?= e($name) ?>" name="<?= e($name) ?>" required>
          <?php foreach ($f['options'] as $k => $l): ?><option value="<?= e($k) ?>" <?= (string) $val === (string) $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
      <?php else: ?>
        <input class="form-control<?= $cls ?>" id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= $f['type'] === 'date' ? 'date' : ($f['type'] === 'number' ? 'number' : 'text') ?>" value="<?= e($val) ?>" <?= str_contains($f['rule'] ?? '', 'required') ? 'required' : '' ?> <?= $f['type'] === 'number' ? 'min="0"' : 'maxlength="120"' ?>>
      <?php endif; ?>
      <div class="invalid-feedback d-block"><?= e($err ?? '') ?></div></div>
    <?php endif; ?>
  <?php endforeach; ?>
  <button class="btn btn-ec" type="submit">Enregistrer</button> <a class="btn btn-link" href="/admin/ref/<?= e($entity) ?>">Annuler</a>
</form>
