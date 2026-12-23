<?php /** @var App\Core\View $v */
$id = $identity ?? require __DIR__ . '/_identity.php';
?>
<?php $cs = $carousel; $multi = $news !== []; $auto = $multi && $cs['autoplay'] === 1; $quote = $cs['quote'] === 1 && $id['hero']['quote'] !== ''; ?>
<div id="home-carousel" class="carousel slide<?= $cs['fade'] ? ' carousel-fade' : '' ?> home-carousel"<?= $multi ? ' aria-roledescription="carrousel"' : '' ?><?= $auto ? ' data-autoplay data-interval="' . (int) $cs['interval'] . '" data-hover="' . (int) $cs['hover'] . '"' : '' ?>>
<div class="carousel-inner">
<div class="carousel-item active">
<?php $h = $id['hero']; $std = $h['photo'] === 'accompagnement-individuel'; $w = preg_split('/\s+/u', trim($h['title'])) ?: []; $hEnd = implode(' ', array_splice($w, count($w) > 2 ? -2 : -1)); ?>
<section class="site-hero site-hero-home<?= $std ? '' : ' slide-img' ?>" aria-label="Présentation du CESPSY">
  <?php if ($std): ?><div class="hero-photo" role="img" aria-label="<?= e($h['alt']) ?>"></div>
  <?php elseif ($h['src'] !== null): ?><div class="hero-photo"><img src="<?= e($h['src']) ?>" alt="<?= e($h['alt']) ?>"></div><?php endif; ?>
  <div class="container hero-inner">
    <div class="hero-text">
      <h1><?= e(implode(' ', $w)) ?> <em><?= e($hEnd) ?></em></h1>
      <?php if ($h['lead'] !== ''): ?><p class="lead"><?= e($h['lead']) ?></p><?php endif; ?>
      <div class="d-flex flex-nowrap gap-2 mt-3 hero-actions">
        <?php if ($h['btn1_label'] !== '' && $h['btn1_link'] !== ''): ?><a class="btn btn-orange btn-pill btn-lg" href="<?= e($h['btn1_link']) ?>"><?= e($h['btn1_label']) ?> <?= icon('arrow', 18) ?></a><?php endif; ?>
        <?php if ($h['btn2_label'] !== '' && $h['btn2_link'] !== ''): ?><a class="btn btn-light btn-pill btn-lg" href="<?= e($h['btn2_link']) ?>"><?php if ($h['btn2_link'] === '/site/formulaires/rendez-vous'): ?><?= icon('calendar', 18) ?> <?php endif; ?><?= e($h['btn2_label']) ?></a><?php endif; ?>
      </div>
    </div>
  </div>
  <?php if ($quote): ?><div class="hero-swoosh d-none d-md-flex"><p class="quote mb-0">« <?= e($id['hero']['quote']) ?> »</p></div><?php endif; ?>
</section>
</div>
<?php foreach ($news as $n): $words = preg_split('/\s+/u', trim((string) $n['title'])) ?: []; $end = implode(' ', array_splice($words, -min(2, max(0, count($words) - 1)) ?: count($words))); ?>
<div class="carousel-item">
<section class="site-hero site-hero-home slide-news slide-img" aria-label="Actualité">
  <div class="hero-photo"><img src="<?= e($n['cover_src'] ?: '/site/photo/accompagnement-individuel') ?>" alt="<?= e($n['cover_src'] ? $n['cover_alt'] : '') ?>" loading="lazy"></div>
  <div class="container hero-inner">
    <div class="hero-text">
      <div class="slide-kicker">Actualités &amp; événements · <?= e(fr_date((string) $n['published_at'])) ?></div>
      <h2><?= e(implode(' ', $words)) ?> <em><?= e($end) ?></em></h2>
      <p class="lead"><?= e($n['summary']) ?></p>
      <div class="d-flex flex-nowrap gap-2 mt-3 hero-actions">
        <a class="btn btn-orange btn-pill btn-lg" href="/site/actualites/<?= e($n['slug']) ?>">Lire la suite <?= icon('arrow', 18) ?></a>
        <a class="btn btn-light btn-pill btn-lg" href="/site/actualites">Toutes les actualités</a>
      </div>
    </div>
  </div>
  <?php if ($quote): ?><div class="hero-swoosh d-none d-md-flex"><p class="quote mb-0">« <?= e($id['hero']['quote']) ?> »</p></div><?php endif; ?>
</section>
</div>
<?php endforeach; ?>
</div>
<?php if ($multi): ?>
<div class="home-carousel-nav">
  <?php if ($cs['arrows']): ?><button type="button" data-bs-target="#home-carousel" data-bs-slide="prev" aria-label="Diapositive précédente">‹</button><?php endif; ?>
  <?php if ($auto): ?><button type="button" data-carousel-pause aria-pressed="false" aria-label="Arrêter le défilement">❚❚</button><?php endif; ?>
  <?php if ($cs['arrows']): ?><button type="button" data-bs-target="#home-carousel" data-bs-slide="next" aria-label="Diapositive suivante">›</button><?php endif; ?>
</div>
<?php endif; ?>
</div>

<div class="container">
  <div class="service-strip p-2 mb-5"><div class="row g-0">
    <?php foreach ($id['strip'] as [$ico, $label, $cls, $slug]): ?>
    <div class="col-6 col-md-4 col-lg-2"><?php if (in_array($slug, $live, true)): ?><a class="item <?= e($cls) ?>" href="/site/pages/<?= e($slug) ?>"><?= icon($ico, 32) ?><?= e($label) ?></a><?php else: ?><div class="item <?= e($cls) ?>"><?= icon($ico, 32) ?><?= e($label) ?></div><?php endif; ?></div>
    <?php endforeach; ?>
  </div></div>

  <?php $ab = $id['about']; $title = preg_split('/\s+(?=\S+$)/u', $ab['title']) ?: ['']; ?>
  <section class="row g-3 g-lg-4 align-items-center mb-5 about-row">
    <?php if ($ab['src'] !== null): ?><div class="col-5 col-lg-4"><img class="site-photo" src="<?= e($ab['src']) ?>" alt="<?= e($ab['alt']) ?>" width="1100" height="619" loading="lazy"></div><?php endif; ?>
    <div class="<?= $ab['src'] !== null ? 'col-7 col-lg-4' : 'col-12 col-lg-8' ?>">
      <?php if ($ab['title'] !== ''): ?><h2 class="h3 fw-bold bar-title"><?php if (count($title) === 2): ?><?= e($title[0]) ?> <span class="text-orange-dark"><?= e($title[1]) ?></span><?php else: ?><?= e($title[0]) ?><?php endif; ?></h2><?php endif; ?>
      <?php $about = $doc ? plain_excerpt((string) $doc['body'], 270) : ''; ?>
      <p class="about-text"><?= e($about !== '' ? $about : "Le CESPSY est une structure de référence en Côte d'Ivoire, dédiée à l'épanouissement, à l'inclusion et à l'autonomie des enfants ayant des troubles du neurodéveloppement. Il réunit une équipe pluridisciplinaire qui offre un accompagnement global, individualisé et bienveillant.") ?></p>
      <a class="btn btn-outline-primary btn-pill mt-2" href="/site/pages/presentation">En savoir plus <?= icon('arrow', 16) ?></a>
    </div>
    <div class="col-lg-4 d-none d-md-block"><?php $rows = array_filter($ab['mission'], static fn (array $m): bool => $m[0] !== '' || $m[1] !== ''); if ($rows !== []): ?><div class="mission-box">
      <?php foreach ($rows as $i => [$head, $text]): ?>
      <div class="row-item"><span class="ico-round"><?= icon(['target', 'eye', 'star'][$i], 26) ?></span><div><strong><?= e($head) ?></strong><div class="small"><?= e($text) ?></div></div></div>
      <?php endforeach; ?>
    </div><?php endif; ?></div>
  </section>

  <section class="mb-5">
    <h2 class="section-title h3 mb-4">Nos principaux <span>services</span></h2>
    <div class="row g-3 services-row">
      <?php foreach ($id['services'] as [$ico, $label, $photo]): ?>
      <div class="col-6 col-md-4 col-lg"><div class="service-card svc-<?= e($photo) ?>"><div class="svc-photo"></div><div class="svc-label"><?= icon($ico, 24) ?><span><?= e($label) ?></span></div></div></div>
      <?php endforeach; ?>
    </div>
  </section>

  <?php if (array_filter($id['figures'], static fn (array $f): bool => $f[1] !== '' || $f[2] !== '') !== []): ?>
  <section class="figures mb-5">
    <div class="row g-3 align-items-center text-center text-md-start">
      <div class="col-md-3"><div class="h4 mb-0"><?= e($id['figures_title'][0]) ?></div><div><?= e($id['figures_title'][1]) ?></div></div>
      <?php foreach ($id['figures'] as [$ico, $num, $label]): if ($num === '' && $label === '') { continue; } ?>
      <div class="col-6 col-md"><div class="d-flex align-items-center gap-2 justify-content-center justify-content-md-start"><?= icon($ico, 36) ?><div><div class="num fs-5"><?= e($num) ?></div><div class="small"><?= e($label) ?></div></div></div></div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($latest !== []): ?>
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-end mb-3"><h2 class="h4 fw-bold mb-0 text-green-dark">Actualités <span class="text-orange-dark">&amp; événements</span></h2><a class="small fw-semibold" href="/site/actualites">Voir toutes les actualités <?= icon('arrow', 14) ?></a></div>
    <div class="row g-3">
      <?php foreach (array_slice($latest, 0, 3) as $n): ?>
      <div class="col-lg-4"><a class="news-card" href="/site/actualites/<?= e($n['slug']) ?>">
        <?php if ($n['cover_src']): ?><img src="<?= e($n['cover_src']) ?>" alt="<?= e($n['cover_alt']) ?>" width="120" height="90" loading="lazy"><?php endif; ?>
        <div><div class="date"><?= icon('calendar', 14) ?> <?= e(fr_date((string) $n['published_at'])) ?></div>
        <h3 class="h6 mt-1 mb-1"><?= e($n['title']) ?></h3>
        <p class="small mb-0"><?= e($n['summary']) ?></p></div>
      </a></div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="cta-band">
    <div class="d-flex align-items-center gap-3"><?= icon('users', 48) ?><div><h2 class="h4 mb-1">Rejoignez la communauté CESPSY</h2><p class="mb-0">Familles, partenaires, professionnels… Ensemble, offrons à chaque enfant les meilleures chances d'épanouissement.</p></div></div>
    <a class="btn btn-lg btn-pill d-none d-md-inline-flex" href="/site/formulaires/rendez-vous"><?= icon('calendar', 18) ?> Demander un rendez-vous</a>
    <a class="cta-chevron d-md-none" href="/site/formulaires/rendez-vous" aria-label="Demander un rendez-vous"><?= icon('arrow', 20) ?></a>
  </section>
  <?php $identity = $id; require __DIR__ . '/_map.php'; ?>
</div>
