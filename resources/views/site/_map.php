<?php
/** Carte OpenStreetMap de l'emplacement du centre (rien tant que la position GPS n'est pas saisie). @var array<string,mixed> $identity */
$gps = \App\Services\Site\SiteService::coordinates((string) ($identity['gps'] ?? ''));
if ($gps === null) {
    return;
}
[$lat, $lon] = [number_format($gps[0], 6, '.', ''), number_format($gps[1], 6, '.', '')];
$box = implode(',', [number_format($gps[1] - 0.006, 6, '.', ''), number_format($gps[0] - 0.004, 6, '.', ''), number_format($gps[1] + 0.006, 6, '.', ''), number_format($gps[0] + 0.004, 6, '.', '')]);
?>
<section class="mt-4">
  <h2 class="h5 fw-bold text-green-dark">Où nous trouver</h2>
  <?php if (($identity['address'] ?? '') !== ''): ?><p class="mb-2"><?= e($identity['address']) ?></p><?php endif; ?>
  <iframe class="site-map" title="Carte de l'emplacement du CESPSY" loading="lazy" sandbox="allow-scripts allow-same-origin allow-popups" src="https://www.openstreetmap.org/export/embed.html?bbox=<?= e(rawurlencode($box)) ?>&amp;layer=mapnik&amp;marker=<?= e(rawurlencode($lat . ',' . $lon)) ?>"></iframe>
  <p class="small mt-1">GPS : <?= e($lat) ?>, <?= e($lon) ?> · <a href="https://www.openstreetmap.org/?mlat=<?= e($lat) ?>&amp;mlon=<?= e($lon) ?>#map=17/<?= e($lat) ?>/<?= e($lon) ?>" target="_blank" rel="noopener noreferrer">Ouvrir la carte en grand</a></p>
</section>
