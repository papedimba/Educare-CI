<?php /** @var App\Core\View $v */
$err = static fn (string $k): string => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : ''; ?>
<form method="post" action="<?= e($action) ?>"><?= $v->csrfField() ?>
  <div class="row g-2 mb-2">
    <div class="col-md-3"><label class="form-label" for="period_start">Début de période</label><input class="form-control" type="date" id="period_start" name="period_start" value="<?= e((string) ($in['period_start'] ?? '')) ?>" required><?= $err('period_start') ?></div>
    <div class="col-md-3"><label class="form-label" for="period_end">Fin de période</label><input class="form-control" type="date" id="period_end" name="period_end" value="<?= e((string) ($in['period_end'] ?? '')) ?>" required></div>
  </div>
  <?php foreach ($fields as $k => $label): ?>
    <div class="mb-2"><label class="form-label" for="<?= e($k) ?>"><?= e($label) ?><?= $k === 'summary' ? ' *' : '' ?></label>
      <textarea class="form-control" id="<?= e($k) ?>" name="<?= e($k) ?>" rows="4" maxlength="3000"<?= $k === 'summary' ? ' required' : '' ?>><?= e((string) ($in[$k] ?? '')) ?></textarea><?= $err($k) ?></div>
  <?php endforeach; ?>
  <div class="form-text mb-2">Faits observés, formulés pour une famille ; aucun diagnostic. Le rapport restera interne tant qu'il n'est pas relu puis publié.</div>
  <button class="btn btn-ec" type="submit">Enregistrer le brouillon</button>
</form>
