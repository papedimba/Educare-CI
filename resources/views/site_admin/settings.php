<?php /** @var App\Core\View $v */ ?>
<form method="post" action="/site-admin/settings" class="row g-3"><?= $v->csrfField() ?>
  <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="enabled" name="enabled" value="1"<?= $enabled ? ' checked' : '' ?>><label class="form-check-label" for="enabled">Site public en ligne (sinon les adresses /site répondent « introuvable »)</label></div></div>
  <div class="col-md-4"><label class="form-label" for="retention">Conservation des demandes reçues (mois)</label><input class="form-control" id="retention" name="retention" type="number" min="1" max="60" value="<?= e((string) $retention) ?>" required></div>
  <div class="col-12"><div class="fw-semibold mb-1">Coordonnées affichées en haut et en bas du site</div><div class="form-text mb-2">Laissez un champ vide pour ne pas l'afficher. Pour afficher les coordonnées de chaque antenne, cochez-la plus bas.</div><div class="row g-2">
    <div class="col-12"><label class="form-label small" for="id-address">Adresse</label><input class="form-control" id="id-address" name="identity[address]" maxlength="200" value="<?= e($identity['address']) ?>"></div>
    <div class="col-md-5"><label class="form-label small" for="id-phone">Téléphone</label><input class="form-control" id="id-phone" name="identity[phone]" maxlength="40" value="<?= e($identity['phone']) ?>"></div>
    <div class="col-md-7"><label class="form-label small" for="id-email">E-mail de contact</label><input class="form-control" id="id-email" name="identity[email]" type="email" maxlength="120" value="<?= e($identity['email']) ?>"></div>
  </div></div>
  <div class="col-12"><div class="fw-semibold mb-1">Chiffres de la bande « Le CESPSY en quelques chiffres »</div><div class="form-text mb-2">N'indiquez que des chiffres exacts et à jour ; videz les deux champs d'une ligne pour la masquer.</div><div class="row g-2">
    <?php foreach ($identity['figures'] as $i => [$fIco, $fNum, $fLab]): ?><div class="col-md-3"><label class="form-label small" for="fig-n-<?= (int) $i ?>">Chiffre <?= (int) $i + 1 ?></label><input class="form-control mb-1" id="fig-n-<?= (int) $i ?>" name="identity[figures][<?= (int) $i ?>][num]" maxlength="20" value="<?= e($fNum) ?>"><input class="form-control" id="fig-l-<?= (int) $i ?>" name="identity[figures][<?= (int) $i ?>][label]" maxlength="40" aria-label="Libellé du chiffre <?= (int) $i + 1 ?>" value="<?= e($fLab) ?>"></div><?php endforeach; ?>
  </div></div>
  <div class="col-12"><div class="fw-semibold mb-1">Antennes affichées sur le site (nom, adresse et téléphone deviennent publics)</div>
    <?php foreach ($antennes as $a): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="a-<?= e($a['uuid']) ?>" name="antennes[]" value="<?= e($a['uuid']) ?>"<?= (int) $a['public_listed'] === 1 ? ' checked' : '' ?>><label class="form-check-label" for="a-<?= e($a['uuid']) ?>"><?= e($a['name']) ?><?= $a['address'] ? ' — ' . e($a['address']) : '' ?><?= $a['phone'] ? ' — ' . e($a['phone']) : '' ?></label></div><?php endforeach; ?></div>
  <div class="col-12"><div class="fw-semibold mb-1">Réseaux sociaux (liens https ; laissez vide pour garder l'icône sans lien)</div><div class="row g-2">
    <?php foreach (App\Services\Site\SiteService::SOCIAL as $k => [$lab]): ?><div class="col-md-6"><label class="form-label small" for="social-<?= e($k) ?>"><?= e($lab) ?></label><input class="form-control" id="social-<?= e($k) ?>" name="social[<?= e($k) ?>]" type="url" maxlength="200" placeholder="https://" value="<?= e($social[$k] ?? '') ?>"></div><?php endforeach; ?>
  </div></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Enregistrer</button></div>
</form>
