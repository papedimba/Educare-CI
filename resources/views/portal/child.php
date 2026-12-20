<?php
/** @var App\Core\View $v */
$base = '/portal/children/' . $link['uuid'];
$p = $link['perms'];
$initials = mb_strtoupper(mb_substr((string) $link['first_name'], 0, 1) . mb_substr((string) $link['last_name'], 0, 1));
$tiles = [
    [$p['portal.followups.view'], '/followups', 'Suivi et comptes rendus', 'clipboard', ''],
    [$p['portal.appointments.view'], '/appointments', 'Rendez-vous', 'calendar', ''],
    [$p['portal.attendance.view'], '/attendance', 'Présences', 'check', ''],
    [$p['portal.documents.view'], '/reportcards', 'Bulletins', 'book', ''],
    [$p['portal.documents.view'], '/documents', 'Documents', 'folder', ''],
    [$p['portal.messages.use'], '/messages', 'Messages', 'chat', 'orange'],
    [$p['portal.invoices.view'], '/invoices', 'Factures et reçus', 'wallet', 'orange'],
    [$p['portal.boarding.view'], '/boarding', 'Internat', 'bed', ''],
    [$p['portal.support.view'], '/support', 'Soutien scolaire', 'puzzle', ''],
    [$p['portal.leisure.view'], '/leisure', 'Loisirs', 'ball', ''],
    [$p['portal.coaching.view'] || $p['portal.coaching.register'], '/coaching', 'Coaching parental', 'heart', ''],
    [$p['portal.intervention.view'], '/interventions', 'Interventions scolaires', 'graduation', ''],
    [true, '/requests', 'Mes demandes', 'mail', 'orange'],
];
$next = $summary['next_appointment'];
?>
<section class="child-hero mb-3">
  <div class="avatar" aria-hidden="true"><?= e($initials) ?></div>
  <div>
    <div class="h5 mb-0"><?= e($link['first_name'] . ' ' . $link['last_name']) ?></div>
    <div class="small opacity-75">Matricule <?= e($link['matricule']) ?> · <?= e(App\Services\GuardianService::RELATIONSHIPS[$link['relationship']] ?? $link['relationship']) ?></div>
  </div>
</section>
<?php if ($link['restriction_note']): ?><div class="alert alert-warning small">Certaines informations ne vous sont pas accessibles sur décision de l'établissement.</div><?php endif; ?>

<div class="row g-3 mb-3">
  <?php if ($p['portal.appointments.view']): ?>
  <div class="col-md-6"><a class="peek tone-green" href="<?= e($base) ?>/appointments"><?= icon('calendar', 28) ?><div><div class="fw-semibold">Prochain rendez-vous</div>
    <?php if ($next): ?><div><?= e(App\Core\Time::local($next['starts_at'])) ?> · <?= e(App\Services\AppointmentService::KINDS[$next['kind']] ?? $next['kind']) ?><?= $next['status'] === 'DEMANDE' ? ' (en attente de confirmation)' : '' ?></div>
    <?php else: ?><div class="small">Aucun rendez-vous à venir.</div><?php endif; ?></div></a></div>
  <?php endif; ?>
  <?php if ($p['portal.followups.view']): ?>
  <div class="col-md-6"><a class="peek tone-orange" href="<?= e($base) ?>/followups"><?= icon('clipboard', 28) ?><div><div class="fw-semibold">Suivis partagés</div>
    <div class="small"><?= $summary['followups_unread'] > 0 ? (int) $summary['followups_unread'] . ' non lu(s)' : 'Tout est lu.' ?></div></div></a></div>
  <?php endif; ?>
  <?php if ($p['portal.messages.use']): ?>
  <div class="col-md-6"><a class="peek tone-blue" href="<?= e($base) ?>/messages"><?= icon('chat', 28) ?><div><div class="fw-semibold">Échanger avec l'équipe</div>
    <div class="small"><?= $summary['unread'] > 0 ? (int) $summary['unread'] . ' message(s) non lu(s)' : 'Poser une question, partager une information.' ?></div></div></a></div>
  <?php endif; ?>
</div>

<h2 class="h6 text-uppercase text-muted mb-2">Rubriques</h2>
<div class="row g-2 g-md-3">
  <?php foreach ($tiles as [$ok, $path, $label, $ico, $cls]): if ($ok): ?>
  <div class="col-6 col-md-4 col-lg-3"><a class="quick-link <?= e($cls) ?>" href="<?= e($base . $path) ?>"><?= icon($ico, 30) ?><span><?= e($label) ?></span></a></div>
  <?php endif; endforeach; ?>
</div>
<p class="text-muted small mt-3">Seules les informations que l'établissement a rendues accessibles pour vous sont affichées.</p>
