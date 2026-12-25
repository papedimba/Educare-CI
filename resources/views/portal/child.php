<?php
/** @var App\Core\View $v */
$base = '/portal/children/' . $link['uuid'];
$p = $link['perms'];
$initials = mb_strtoupper(mb_substr((string) $link['first_name'], 0, 1) . mb_substr((string) $link['last_name'], 0, 1));
$age = age_years($link['birth_date'] ?? null);
$next = $summary['next_appointment'];
$total = (int) $summary['followups_total'];
$unread = (int) $summary['followups_unread'];
$read = max(0, $total - $unread);
$pct = $total > 0 ? (int) round(100 * $read / $total) : null;
$kindLabels = App\Services\ClinicalAccess::KIND_LABELS;
$kindIcon = ['SEANCE' => ['clipboard', 'pink'], 'BILAN' => ['chart', 'blue'], 'EVALUATION' => ['check', 'purple'], 'OBSERVATION' => ['eye', 'purple'], 'ABC' => ['activity', 'blue']];
?>
<?php if (isset($mfa) && !$mfa): ?><div class="alert alert-info small">Pour mieux protéger les informations de votre enfant, nous vous recommandons d'activer la double authentification. <a href="/mfa/setup">Activer</a></div><?php endif; ?>

<section class="pa-section" aria-labelledby="kids-title">
  <div class="pa-head"><h2 id="kids-title"><?= icon('users', 24) ?> Mes enfants</h2></div>
  <div class="pa-kids">
    <?php foreach ($children as $c): $sel = $c['uuid'] === $link['uuid']; $a = age_years($c['birth_date'] ?? null); ?>
    <a class="pa-kid<?= $sel ? ' selected' : '' ?>" href="/portal/children/<?= e($c['uuid']) ?>"<?= $sel ? ' aria-current="true"' : '' ?>>
      <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $c['first_name'], 0, 1) . mb_substr((string) $c['last_name'], 0, 1))) ?></span>
      <span class="who"><strong><?= e(mb_strtoupper((string) $c['last_name']) . ' ' . $c['first_name']) ?></strong><small><?= $a !== null ? (int) $a . ' ans' : '' ?></small></span>
      <?= $sel ? '<span class="tick">' . icon('check', 18) . '</span>' : '<span class="chev">' . icon('arrow', 18) . '</span>' ?>
    </a>
    <?php endforeach; ?>
  </div>
</section>
<!--pa-tabs-->
<?php if ($link['restriction_note']): ?><div class="alert alert-warning small">Certaines informations ne vous sont pas accessibles sur décision de l'établissement.</div><?php endif; ?>

<div class="row g-2 mb-3">
  <div class="col-<?= $p['portal.followups.view'] ? '7' : '12' ?>"><section class="pa-card h-100">
    <h2><?= icon('user', 20) ?> Mon enfant : <?= e(mb_strtoupper((string) $link['last_name']) . ' ' . $link['first_name']) ?></h2>
    <div class="d-flex gap-2 align-items-start">
      <span class="pa-photo" aria-hidden="true"><?= e($initials) ?></span>
      <ul class="pa-facts">
        <?php if ($age !== null): ?><li><?= icon('calendar', 16) ?> <?= (int) $age ?> ans</li><?php endif; ?>
        <li><?= icon('folder', 16) ?> <?= e($link['matricule']) ?></li>
        <?php if ($summary['since']): ?><li><?= icon('clipboard', 16) ?> Inscrit depuis : <?= e(fr_month($summary['since'])) ?></li><?php endif; ?>
      </ul>
    </div>
  </section></div>
  <?php if ($p['portal.followups.view']): ?>
  <div class="col-5"><section class="pa-card h-100">
    <h2><?= icon('chart', 20) ?> Suivis lus</h2>
    <?php if ($pct === null): ?><p class="small text-muted mb-0">Aucun suivi partagé pour le moment.</p>
    <?php else: ?>
      <div class="pa-ring"><?= chart_donut([['label' => 'Lus', 'value' => $read, 'class' => 'green'], ['label' => 'Non lus', 'value' => $unread, 'class' => 'orange']], 'Suivis partagés lus', $read . '/' . $total) ?></div>
      <p class="small mb-0 text-center"><?= (int) $read ?> sur <?= (int) $total ?> lus</p>
    <?php endif; ?>
  </section></div>
  <?php endif; ?>
</div>

<?php if ($p['portal.followups.view']): ?>
<section class="pa-card mb-3">
  <div class="pa-head"><h2><?= icon('clipboard', 22) ?> Derniers comptes rendus</h2><a href="<?= e($base) ?>/followups">Voir tout <?= icon('arrow', 14) ?></a></div>
  <?php if ($summary['recent'] === []): ?><p class="small text-muted mb-0">Aucun compte rendu partagé pour le moment.</p><?php endif; ?>
  <ul class="pa-list">
    <?php foreach ($summary['recent'] as $rec): [$ico, $tone] = $kindIcon[$rec['kind']] ?? ['clipboard', 'purple']; ?>
    <li><a href="<?= e($base) ?>/followups/<?= e($rec['uuid']) ?>">
      <span class="chip chip-<?= e($tone) ?>"><?= icon($ico, 20) ?></span>
      <span class="title"><?= e($kindLabels[$rec['kind']] ?? $rec['kind']) ?></span>
      <span class="date"><?= e(fr_date($rec['occurred_at'])) ?></span>
      <span class="pill<?= (int) $rec['is_read'] === 0 ? ' pill-new' : '' ?>"><?= (int) $rec['is_read'] === 0 ? 'Nouveau' : 'Publié' ?></span>
      <?= icon('arrow', 16) ?>
    </a></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<div class="row g-2 mb-3">
  <?php if ($p['portal.appointments.view']): ?>
  <div class="col-6"><a class="pa-tile tile-green" href="<?= e($base) ?>/appointments"><?= icon('calendar', 30) ?>
    <span><strong>Prochain rendez-vous</strong>
    <?php if ($next): ?><span class="d-block"><?= e(fr_date($next['starts_at'], true)) ?></span><span class="d-block small"><?= e(App\Services\AppointmentService::KINDS[$next['kind']] ?? $next['kind']) ?><?= $next['status'] === 'DEMANDE' ? ' · en attente' : '' ?></span>
    <?php else: ?><span class="d-block small">Aucun rendez-vous à venir.</span><?php endif; ?></span><?= icon('arrow', 14, 'ms-auto flex-none') ?></a></div>
  <?php endif; ?>
  <?php if ($p['portal.messages.use']): ?>
  <div class="col-6"><a class="pa-tile tile-orange" href="<?= e($base) ?>/messages"><?= icon('chat', 30) ?>
    <span><strong>Échanger avec l'équipe</strong><span class="d-block small"><?= $summary['unread'] > 0 ? (int) $summary['unread'] . ' message(s) non lu(s)' : 'Poser une question, partager une information' ?></span></span><?= icon('arrow', 14, 'ms-auto flex-none') ?></a></div>
  <?php endif; ?>
</div>
<p class="text-muted small">Seules les informations que l'établissement a rendues accessibles pour vous sont affichées.</p>
