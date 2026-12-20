<?php /** @var App\Core\View $v */ ?>
<?php $bannerKey = 'antennes'; $bannerTitle = 'Nos antennes'; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<div class="row g-3">
  <?php foreach ($antennes as $a): ?>
    <div class="col-md-6"><div class="card h-100"><div class="card-body">
      <h2 class="h6"><?= e($a['name']) ?></h2>
      <?php if ($a['address']): ?><div><?= e($a['address']) ?></div><?php endif; ?>
      <?php if ($a['phone']): ?><div>Tél. : <?= e($a['phone']) ?></div><?php endif; ?>
    </div></div></div>
  <?php endforeach; ?>
</div>
</div>
