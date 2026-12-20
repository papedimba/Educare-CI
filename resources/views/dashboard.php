<?php /** @var App\Core\View $v */
$tiles = [
    ['antennes', 'Antennes', 'building', 'tone-purple'],
    ['users', 'Utilisateurs', 'users', 'tone-orange'],
    ['children', 'Enfants (dossiers)', 'heart', 'tone-green'],
    ['inscrits', 'Inscrits', 'check', 'tone-blue'],
    ['preinscrits', 'En préinscription, évaluation ou attente', 'clipboard', 'tone-orange'],
];
$quick = [
    [$v->can('children.view'), '/children', 'Enfants et dossiers', 'users', ''],
    [$v->can('clinical.view') || $v->can('clinical.supervise'), '/care/children', 'Suivi et comptes rendus', 'clipboard', ''],
    [$v->can('sessions.view') || $v->can('sessions.schedule') || $v->can('sessions.manage'), '/care/sessions', 'Séances', 'activity', ''],
    [$v->can('appointments.view') || $v->can('appointments.manage'), '/planning/appointments', 'Rendez-vous', 'calendar', ''],
    [$v->can('boarding.view') || $v->can('boarding.manage'), '/boarding', 'Internat', 'bed', ''],
    [$v->can('aesh.view'), '/aesh', 'Formation AESH', 'graduation', ''],
    [$v->can('billing.view') || $v->can('catalog.manage'), '/finance/invoices', 'Finances et paiements', 'wallet', 'orange'],
    [$v->can('reports.finance'), '/finance/reports', 'Rapports', 'chart', 'orange'],
    [$v->can('dashboard.direction'), '/direction', 'Tableau de direction', 'chart', 'orange'],
    [$v->can('portal.messages.staff'), '/portal-admin/messages', 'Messages des parents', 'chat', ''],
    [$v->can('clinical.review'), '/care/review', 'Comptes rendus à relire', 'check', 'orange'],
];
$quick = array_values(array_filter($quick, static fn (array $q): bool => $q[0]));
?>
<section class="welcome mb-4">
  <h2>Bienvenue sur la plateforme <span>CESPSY</span></h2>
  <p>Suivi, coordination et accompagnement pour l'inclusion et l'épanouissement de chaque enfant.</p>
</section>
<div class="row g-3 mb-4">
  <?php foreach ($tiles as [$k, $l, $ico, $tone]): if (isset($stats[$k])): ?>
  <div class="col-6 col-md-4 col-xl"><div class="stat-tile <?= e($tone) ?>"><span class="ico"><?= icon($ico, 24) ?></span><span><span class="num d-block"><?= e($stats[$k]) ?></span><span class="lbl"><?= e($l) ?></span></span></div></div>
  <?php endif; endforeach; ?>
</div>
<?php if ($quick !== []): ?>
<h2 class="h6 text-uppercase text-muted mb-2">Accès rapides</h2>
<div class="row g-2 g-md-3 mb-4">
  <?php foreach ($quick as [, $href, $label, $ico, $cls]): ?>
  <div class="col-6 col-md-4 col-xl-3"><a class="quick-link <?= e($cls) ?>" href="<?= e($href) ?>"><?= icon($ico, 30) ?><span><?= e($label) ?></span></a></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="card"><div class="card-body">
  <h2 class="h6">Votre périmètre</h2>
  <?php if ($antennes === []): ?>
    <p class="text-muted mb-0">Aucune antenne n'est rattachée à votre compte.</p>
  <?php else: ?>
    <p class="mb-0"><?= e(implode(', ', $antennes)) ?></p>
  <?php endif; ?>
</div></div>
