<?php
/** @var array<string,string> $social liens renseignés dans les réglages (vides : icône sans lien) */
?>
<span class="social-links"><span class="social-label">Suivez-nous :</span>
<?php foreach (App\Services\Site\SiteService::SOCIAL as $k => [$lab]): $u = (string) (($social ?? [])[$k] ?? ''); ?>
  <?php if ($u !== ''): ?><a class="soc soc-<?= e($k) ?>" href="<?= e($u) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($lab) ?> (s'ouvre dans un nouvel onglet)"><?= social_icon($k, 16) ?></a><?php else: ?><span class="soc soc-<?= e($k) ?>" aria-hidden="true"><?= social_icon($k, 16) ?></span><?php endif; ?>
<?php endforeach; ?></span>
