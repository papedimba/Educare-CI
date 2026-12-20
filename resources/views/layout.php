<?php /** @var App\Core\View $v */ ?>
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1f5f8b">
<title><?= e($title ?? 'EDUCARE CI') ?> — EDUCARE CI</title>
<link href="/assets/vendor/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-xxl navbar-dark bg-ec no-print">
  <div class="container-fluid">
    <a class="navbar-brand" href="/">EDUCARE CI</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Menu">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link<?= $v->currentPath === '/' ? ' active' : '' ?>" href="/">Tableau de bord</a></li>
        <?php if ($v->can('coaching.view') || $v->can('coaching.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/coaching') ?>" href="/coaching">Coaching</a></li><?php endif; ?>
        <?php if ($v->can('whatsapp.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/whatsapp') ?>" href="/whatsapp">WhatsApp</a></li><?php endif; ?>
        <?php if ($v->can('site.edit') || $v->can('site.publish') || $v->can('site.requests')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/site-admin') ?>" href="<?= $v->can('site.requests') && !$v->can('site.edit') ? '/site-admin/requests' : '/site-admin' ?>">Site public</a></li><?php endif; ?>
        <?php if ($v->can('intervention.view') || $v->can('intervention.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/interventions') ?>" href="/interventions">Écoles</a></li><?php endif; ?>
        <?php if ($v->can('leisure.view') || $v->can('leisure.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/leisure') ?>" href="/leisure">Loisirs</a></li><?php endif; ?>
        <?php if ($v->can('support.view') || $v->can('support.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/support') ?>" href="/support">Soutien</a></li><?php endif; ?>
        <?php if ($v->can('aesh.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/aesh') ?>" href="/aesh">Formation AESH</a></li><?php endif; ?>
        <?php if ($v->can('boarding.view') || $v->can('boarding.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/boarding') ?>" href="/boarding">Internat</a></li><?php endif; ?>
        <?php if ($v->can('dashboard.direction')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/direction') ?>" href="/direction">Direction</a></li><?php endif; ?>
        <?php if ($v->can('children.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/children') ?>" href="/children">Enfants</a></li><?php endif; ?>
        <?php if ($v->can('clinical.view') || $v->can('clinical.supervise')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/care/children') ?>" href="/care/children">Suivi</a></li><?php endif; ?>
        <?php if ($v->can('sessions.view') || $v->can('sessions.schedule') || $v->can('sessions.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/care/sessions') ?>" href="/care/sessions">Séances</a></li><?php endif; ?>
        <?php if ($v->can('clinical.review')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/care/review') ?>" href="/care/review">À relire</a></li><?php endif; ?>
        <?php if ($v->can('assessment.templates.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/care/templates') ?>" href="/care/templates">Modèles</a></li><?php endif; ?>
        <?php if ($v->can('appointments.view') || $v->can('appointments.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/planning/appointments') ?>" href="/planning/appointments">Rendez-vous</a></li><?php endif; ?>
        <?php if ($v->can('leaves.request') || $v->can('leaves.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/planning/leaves') ?>" href="/planning/leaves">Congés</a></li><?php endif; ?>
        <?php if ($v->can('timetable.view') || $v->can('timetable.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/school/groups') ?>" href="/school/groups">Classes</a></li><?php endif; ?>
        <?php if ($v->can('school.view') || $v->can('school.read_all') || $v->can('school.grade') || $v->can('school.grade_all')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/school/grades') ?>" href="/school/grades">Notes</a></li><?php endif; ?>
        <?php if ($v->can('attendance.view') || $v->can('attendance.take')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/school') ?>" href="/school/attendance">Présences</a></li><?php endif; ?>
        <?php if ($v->can('billing.view') || $v->can('catalog.manage')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/finance/invoices') ?>" href="/finance/invoices">Factures</a></li><?php endif; ?>
        <?php if ($v->can('payments.view') || $v->can('payments.receive')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/finance/payments') ?>" href="/finance/payments">Encaissements</a></li><?php endif; ?>
        <?php if ($v->can('expenses.view') || $v->can('expenses.create')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/finance/expenses') ?>" href="/finance/expenses">Dépenses</a></li><?php endif; ?>
        <?php if ($v->can('cash.close')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/finance/cash-closings') ?>" href="/finance/cash-closings">Clôture caisse</a></li><?php endif; ?>
        <?php if ($v->can('reports.finance')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/finance/reports') ?>" href="/finance/reports">Rapports</a></li><?php endif; ?>
        <?php if ($v->can('hr.view') || $v->can('payroll.prepare') || $v->can('payroll.validate') || $v->can('payroll.pay')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/hr') ?>" href="/hr/contracts">Personnel et paie</a></li><?php endif; ?>
        <?php if ($v->can('subscriptions.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/operations') ?>" href="/operations/subscriptions">Transport et cantine</a></li><?php endif; ?>
        <?php if ($v->can('acct.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/finance/accounting') ?>" href="/finance/accounting/entries">Comptabilité</a></li><?php endif; ?>
        <?php if ($v->can('portal.requests.handle')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/portal-admin/requests') ?>" href="/portal-admin/requests">Demandes parents</a></li><?php endif; ?>
        <?php if ($v->can('portal.messages.staff')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/portal-admin/messages') ?>" href="/portal-admin/messages">Messages parents</a></li><?php endif; ?>
        <?php if ($v->can('clinical.breakglass.review')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/care/breakglass') ?>" href="/care/breakglass">Accès exceptionnels</a></li><?php endif; ?>
        <?php if ($v->can('admin.antennes.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/admin/antennes') ?>" href="/admin/antennes">Antennes</a></li><?php endif; ?>
        <?php if ($v->can('admin.users.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/admin/users') ?>" href="/admin/users">Utilisateurs</a></li><?php endif; ?>
        <?php if ($v->can('admin.roles.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/admin/roles') ?>" href="/admin/roles">Rôles</a></li><?php endif; ?>
        <?php if ($v->can('admin.reference.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/admin/ref') ?>" href="/admin/ref/school-years">Structure</a></li><?php endif; ?>
        <?php if ($v->can('audit.logs.view')): ?><li class="nav-item"><a class="nav-link<?= $v->active('/admin/audit') ?>" href="/admin/audit">Audit</a></li><?php endif; ?>
      </ul>
      <?php if ($v->user): ?>
      <div class="d-flex align-items-center gap-2 text-white">
        <span class="small"><?= e($v->user['display_name']) ?></span>
        <a class="btn btn-sm btn-outline-light" href="/notifications">Notifications<?= $v->unread > 0 ? ' <span class="badge text-bg-warning">' . (int) $v->unread . '</span>' : '' ?></a>
        <a class="btn btn-sm btn-outline-light" href="/password/change">Mot de passe</a>
        <form method="post" action="/logout" class="m-0"><?= $v->csrfField() ?><button class="btn btn-sm btn-light" type="submit">Déconnexion</button></form>
      </div>
      <?php endif; ?>
    </div>
  </div>
</nav>
<main class="container py-4">
  <?php foreach ($v->flashes() as $f): ?>
    <div class="alert alert-<?= e($f['type']) ?>" role="alert"><?= e($f['message']) ?></div>
  <?php endforeach; ?>
  <h1 class="h3 mb-4"><?= e($title ?? '') ?></h1>
  <?= $content ?>
</main>
<script src="/assets/vendor/bootstrap.bundle.min.js"></script>
<script src="/assets/js/app.js"></script>
</body>
</html>
