<?php
/**
 * Choix d'une image en vignettes (photos du site + images ajoutées), ou envoi depuis l'ordinateur ($psUpload_file, prioritaire).
 * @var string $psId @var string $psName @var string $psSelected @var string $psDefault @var array $photos @var array $media @var bool $psDisabled @var string $psUpload
 */
$psChoices = [['', $psDefault, null]];
foreach ($photos as $psKey => $psPhoto) {
    $psChoices[] = [$psKey, $psPhoto[0], '/site-admin/photo/' . $psKey];
}
foreach ($media as $psMedia) {
    $psChoices[] = ['media:' . $psMedia['uuid'], $psMedia['title'], '/site-admin/media/' . $psMedia['uuid'] . '/file'];
}
?>
<div class="photo-grid" id="<?= e($psId) ?>" role="radiogroup">
<?php foreach ($psChoices as [$psValue, $psLabel, $psSrc]): ?>
  <label class="photo-choice"><input type="radio" name="<?= e($psName) ?>" value="<?= e($psValue) ?>"<?= $psSelected === $psValue ? ' checked' : '' ?><?= !empty($psDisabled) ? ' disabled' : '' ?>>
    <?php if ($psSrc !== null): ?><img src="<?= e($psSrc) ?>" alt="" loading="lazy"><?php else: ?><span class="photo-none" aria-hidden="true"></span><?php endif; ?>
    <span class="photo-name"><?= e($psLabel) ?></span></label>
<?php endforeach; ?>
</div>
<?php if (empty($psDisabled) && $v->can('site.edit')): ?>
<details class="mt-2"><summary class="small fw-semibold">Choisir une image sur mon ordinateur</summary>
  <input class="form-control form-control-sm my-2" type="file" name="<?= e($psUpload) ?>_file" accept="image/jpeg,image/png,image/webp" aria-label="Image sur mon ordinateur (JPEG, PNG ou WebP, 5 Mo au plus)">
  <input class="form-control form-control-sm mb-2" name="<?= e($psUpload) ?>_alt" maxlength="150" placeholder="Description de l'image (obligatoire avec un fichier)" aria-label="Description de l'image">
  <label class="form-check small"><input class="form-check-input" type="checkbox" name="<?= e($psUpload) ?>_rights" value="1"> J'ai le droit de publier cette image et aucun enfant n'y est identifiable sans autorisation écrite.</label>
</details>
<?php endif; ?>
