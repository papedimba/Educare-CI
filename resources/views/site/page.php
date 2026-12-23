<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'presentation'; $bannerPhotoKey = (string) ($pageInfo['banner_photo'] ?? ''); $bannerMediaAlt = (string) ($pageInfo['media_alt'] ?? ''); $bannerLeadOverride = (string) ($pageInfo['banner_intro'] ?? ''); $bannerTitle = (string) $doc['title']; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
  <div class="card"><div class="card-body p-4"><?= rich_text((string) $doc['body']) ?></div></div>
  <div class="mt-3 d-flex flex-wrap gap-2"><a class="btn btn-primary btn-pill" href="/site/formulaires/rendez-vous">Demander un rendez-vous</a><a class="btn btn-outline-primary btn-pill" href="/site/formulaires/contact">Nous contacter</a></div>
  <?php if (($doc['slug'] ?? '') === 'contact') { require __DIR__ . '/_map.php'; } ?>
</div>
