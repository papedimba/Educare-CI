<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = (string) $doc['slug']; $bannerTitle = (string) $doc['title']; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
  <div class="card"><div class="card-body p-4"><div class="pre-wrap"><?= e($doc['body']) ?></div></div></div>
  <div class="mt-3 d-flex flex-wrap gap-2"><a class="btn btn-primary btn-pill" href="/site/formulaires/rendez-vous">Demander un rendez-vous</a><a class="btn btn-outline-primary btn-pill" href="/site/formulaires/contact">Nous contacter</a></div>
</div>
