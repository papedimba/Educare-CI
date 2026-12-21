<?php
/**
 * Liste de choix d'une photo : bibliothèque fournie + images téléversées.
 * @var string $psId @var string $psName @var string $psSelected @var string $psDefault @var array $photos @var array $media @var bool $psDisabled
 */
?>
<select class="form-select" id="<?= e($psId) ?>" name="<?= e($psName) ?>"<?= !empty($psDisabled) ? ' disabled' : '' ?>>
  <option value=""><?= e($psDefault) ?></option>
  <optgroup label="Bibliothèque"><?php foreach ($photos as $k => $ph): ?><option value="<?= e($k) ?>"<?= $psSelected === $k ? ' selected' : '' ?>><?= e($ph[0]) ?></option><?php endforeach; ?></optgroup>
  <?php if ($media !== []): ?><optgroup label="Images téléversées"><?php foreach ($media as $m): ?><option value="media:<?= e($m['uuid']) ?>"<?= $psSelected === 'media:' . $m['uuid'] ? ' selected' : '' ?>><?= e($m['title']) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
</select>
