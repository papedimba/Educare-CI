<?php /** @var App\Core\View $v */
$id = require __DIR__ . '/_identity.php';
?>
<section class="site-hero">
  <div class="container py-5">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <h1>Accompagner chaque enfant vers son <em>plein potentiel</em></h1>
        <p class="lead">Un centre spécialisé dans l'éducation, le suivi psychologique, thérapeutique et l'inclusion des enfants présentant des troubles du neurodéveloppement, notamment l'autisme.</p>
        <div class="d-flex flex-wrap gap-2 mt-3">
          <a class="btn btn-orange btn-pill btn-lg" href="/site/formulaires/preinscription">Demande de préinscription <?= icon('arrow', 18) ?></a>
          <a class="btn btn-light btn-pill btn-lg" href="/site/formulaires/rendez-vous"><?= icon('calendar', 18) ?> Demander un rendez-vous</a>
        </div>
      </div>
      <div class="col-lg-5 text-center">
        <img class="site-hero-photo" src="/assets/img/site/accompagnement-individuel.jpg" alt="Une professionnelle et un enfant construisent ensemble avec des briques de couleur" width="1100" height="619" fetchpriority="high">
        <p class="quote mt-3 mb-0">« Vous n'êtes pas seuls. »</p>
      </div>
    </div>
  </div>
</section>

<div class="container">
  <div class="service-strip p-2 mb-5"><div class="row g-0">
    <?php foreach ($id['strip'] as [$ico, $label, $cls]): ?>
    <div class="col-6 col-md-4 col-lg-2"><div class="item <?= e($cls) ?>"><?= icon($ico, 32) ?><?= e($label) ?></div></div>
    <?php endforeach; ?>
  </div></div>

  <section class="row g-4 align-items-center mb-5">
    <div class="col-lg-8"><div class="row g-4 align-items-center">
      <div class="col-md-6 order-md-2"><img class="site-photo" src="/assets/img/site/batiment.jpg" alt="Façade du centre CESPSY" width="1100" height="619" loading="lazy"></div>
      <div class="col-md-6 order-md-1">
      <h2 class="h3 fw-bold">À propos du <span class="text-orange-dark">CESPSY</span></h2>
      <?php if ($doc): ?>
        <h3 class="h6 text-muted"><?= e($doc['title']) ?></h3>
        <div class="pre-wrap"><?= e($doc['body']) ?></div>
      <?php else: ?>
        <p>Le CESPSY est une structure de référence en Côte d'Ivoire, dédiée à l'épanouissement, à l'inclusion et à l'autonomie des enfants ayant des troubles du neurodéveloppement. Il réunit une équipe pluridisciplinaire qui offre un accompagnement global, individualisé et bienveillant.</p>
      <?php endif; ?>
      <a class="btn btn-outline-primary btn-pill" href="/site/pages/presentation">En savoir plus <?= icon('arrow', 16) ?></a>
      </div>
    </div></div>
    <div class="col-lg-4"><div class="mission-box">
      <div class="row-item"><?= icon('target', 30) ?><div><strong>Notre mission</strong><div class="small">Accompagner, éduquer et inclure</div></div></div>
      <div class="row-item"><?= icon('eye', 30) ?><div><strong>Notre vision</strong><div class="small">Un avenir plus autonome et inclusif pour chaque enfant</div></div></div>
      <div class="row-item"><?= icon('star', 30) ?><div><strong>Nos valeurs</strong><div class="small">Bienveillance · Professionnalisme · Inclusion · Éthique · Collaboration</div></div></div>
    </div></div>
  </section>

  <section class="mb-5">
    <h2 class="section-title h3 mb-4">Nos principaux <span>services</span></h2>
    <div class="row g-3">
      <?php foreach ($id['services'] as [$ico, $label, $photo]): ?>
      <div class="col-6 col-md-4 col-lg"><div class="service-card svc-<?= e($photo) ?>"><?= icon($ico, 30) ?><?= e($label) ?></div></div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="mb-5">
    <h2 class="section-title h3 mb-4">Vie du <span>centre</span></h2>
    <div class="row g-3">
      <?php foreach ($id['gallery'] as [$photo, $caption]): ?>
      <div class="col-md-4"><figure class="gallery-item mb-0"><img src="/assets/img/site/<?= e($photo) ?>.jpg" alt="<?= e($caption) ?>" width="1100" height="619" loading="lazy"><figcaption><?= e($caption) ?></figcaption></figure></div>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="figures mb-5">
    <div class="row g-3 align-items-center text-center text-md-start">
      <div class="col-md-3"><div class="h4 mb-0">Le CESPSY</div><div>en quelques chiffres</div></div>
      <?php foreach ($id['figures'] as [$ico, $num, $label]): ?>
      <div class="col-6 col-md-2"><div class="d-flex align-items-center gap-2 justify-content-center justify-content-md-start"><?= icon($ico, 36) ?><div><div class="num fs-5"><?= e($num) ?></div><div class="small"><?= e($label) ?></div></div></div></div>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if ($news !== []): ?>
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-end mb-3"><h2 class="h4 fw-bold mb-0">Actualités et <span class="text-orange-dark">événements</span></h2><a href="/site/actualites">Voir toutes les actualités</a></div>
    <div class="row g-3">
      <?php foreach ($news as $n): ?>
      <div class="col-md-4"><div class="card news-card h-100"><div class="card-body">
        <div class="date"><?= icon('calendar', 14) ?> <?= e(substr((string) $n['published_at'], 0, 10)) ?></div>
        <h3 class="h6 mt-1"><a href="/site/actualites/<?= e($n['slug']) ?>"><?= e($n['title']) ?></a></h3>
        <p class="small mb-0"><?= e($n['summary']) ?></p>
      </div></div></div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="cta-band d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex align-items-center gap-3"><?= icon('users', 48) ?><div><h2 class="h4 mb-1">Rejoignez la communauté CESPSY</h2><p class="mb-0">Familles, partenaires, professionnels… Ensemble, offrons à chaque enfant les meilleures chances d'épanouissement.</p></div></div>
    <a class="btn btn-lg btn-pill" href="/site/formulaires/rendez-vous"><?= icon('calendar', 18) ?> Demander un rendez-vous</a>
  </section>
</div>
