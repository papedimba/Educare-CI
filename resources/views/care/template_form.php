<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<form method="post" action="<?= e($action) ?>" class="col-lg-8"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <?php if ($t === null): ?><div class="mb-3"><label class="form-label" for="name">Nom du modèle</label><input class="form-control<?= $inv('name') ?>" id="name" name="name" value="<?= e($f('name')) ?>" required maxlength="120"></div><?php endif; ?>
  <div class="mb-3"><label class="form-label" for="specialty">Spécialité (facultatif)</label><select class="form-select" id="specialty" name="specialty"><option value="">— Toutes —</option><?php foreach ($specialties as $k => $l): ?><option value="<?= e($k) ?>"<?= $f('specialty') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="mb-3"><label class="form-label" for="items">Critères (une ligne par critère)</label>
    <textarea class="form-control font-monospace<?= $inv('items') ?>" id="items" name="items" rows="10" required><?= e($f('items')) ?></textarea>
    <div class="form-text">Format : <code>libellé|type|paramètre</code>. Types : <code>echelle|0-4</code>, <code>texte</code>, <code>choix|Acquis,En cours,Non acquis</code>. Un modèle ne doit contenir aucune donnée d'enfant.</div></div>
  <button class="btn btn-ec" type="submit">Enregistrer</button> <a class="btn btn-link" href="/care/templates">Annuler</a>
</form>
