<?php /** @var App\Core\View $v */ ?>
<form method="post" action="/site-admin/settings" class="row g-3"><?= $v->csrfField() ?>
  <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="enabled" name="enabled" value="1"<?= $enabled ? ' checked' : '' ?>><label class="form-check-label" for="enabled">Site public en ligne (sinon les adresses /site répondent « introuvable »)</label></div></div>
  <div class="col-md-4"><label class="form-label" for="retention">Conservation des demandes reçues (mois)</label><input class="form-control" id="retention" name="retention" type="number" min="1" max="60" value="<?= e((string) $retention) ?>" required></div>
  <div class="col-12"><div class="fw-semibold mb-1">Antennes affichées sur le site (nom, adresse et téléphone deviennent publics)</div>
    <?php foreach ($antennes as $a): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="a-<?= e($a['uuid']) ?>" name="antennes[]" value="<?= e($a['uuid']) ?>"<?= (int) $a['public_listed'] === 1 ? ' checked' : '' ?>><label class="form-check-label" for="a-<?= e($a['uuid']) ?>"><?= e($a['name']) ?><?= $a['address'] ? ' — ' . e($a['address']) : '' ?><?= $a['phone'] ? ' — ' . e($a['phone']) : '' ?></label></div><?php endforeach; ?></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Enregistrer</button></div>
</form>
