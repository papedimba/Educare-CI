<?php /** @var App\Core\View $v
 * Bandeau des pages intérieures du site public.
 * @var string $bannerKey clé dans _identity.php (banners)
 * @var string $bannerTitle titre de la page (h1)
 */
$bannerId = require __DIR__ . '/_identity.php';
[$bannerPhoto, $bannerAlt, $bannerLead] = $bannerId['banners'][$bannerKey] ?? $bannerId['banners']['presentation'];
?>
<section class="site-hero site-banner">
  <div class="container py-4 py-lg-5">
    <div class="row align-items-center g-4">
      <div class="col-md-7">
        <h1><?= e($bannerTitle) ?></h1>
        <p class="lead mb-0"><?= e($bannerLead) ?></p>
      </div>
      <div class="col-md-5 text-center text-md-end">
        <img class="site-banner-photo" src="/assets/img/site/<?= e($bannerPhoto) ?>.jpg" alt="<?= e($bannerAlt) ?>" width="1100" height="619" loading="eager">
      </div>
    </div>
  </div>
</section>
