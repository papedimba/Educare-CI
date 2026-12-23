<?php /** @var App\Core\View $v
 * Bandeau des pages intérieures du site public.
 * @var string $bannerKey clé dans _identity.php (banners)
 * @var string $bannerTitle titre de la page (h1)
 * @var string|null $bannerPhotoKey (facultatif) photo de la bibliothèque ; avec $bannerLeadOverride (phrase d'introduction)
 */
$bannerId = require __DIR__ . '/_identity.php';
if (isset($bannerPhotoKey)) { // page libre ou page du socle : photo choisie dans la bibliothèque, phrase saisie par la direction
    $bannerSrc = null;
    if (str_starts_with($bannerPhotoKey, 'media:') && (string) ($bannerMediaAlt ?? '') !== '') { // image téléversée
        $bannerSrc = '/site/media/' . substr($bannerPhotoKey, 6);
        [$bannerPhoto, $bannerAlt] = ['', (string) $bannerMediaAlt];
    } else {
        $lib = \App\Services\Site\SiteCmsService::PHOTOS[$bannerPhotoKey] ?? \App\Services\Site\SiteCmsService::PHOTOS['batiment'];
        $bannerPhoto = isset(\App\Services\Site\SiteCmsService::PHOTOS[$bannerPhotoKey]) ? $bannerPhotoKey : 'batiment';
        $bannerAlt = $lib[1];
    }
    $bannerLead = (string) ($bannerLeadOverride ?? '');
} else {
    [$bannerPhoto, $bannerAlt, $bannerLead] = $bannerId['banners'][$bannerKey] ?? $bannerId['banners']['presentation'];
}
if (($bannerSrc ?? null) === null) {
    $bannerSrc = '/site/photo/' . $bannerPhoto;
    $bannerAlt = $photoAlt[$bannerPhoto] ?? $bannerAlt;
}
?>
<section class="site-hero site-banner">
  <div class="container py-4 py-lg-5">
    <div class="row align-items-center g-4">
      <div class="col-md-7">
        <h1><?= e($bannerTitle) ?></h1>
        <?php if ($bannerLead !== ''): ?><p class="lead mb-0"><?= e($bannerLead) ?></p><?php endif; ?>
      </div>
      <div class="col-md-5 text-center text-md-end">
        <img class="site-banner-photo" src="<?= e($bannerSrc) ?>" alt="<?= e($bannerAlt) ?>" width="1100" height="619" loading="eager">
      </div>
    </div>
  </div>
</section>
