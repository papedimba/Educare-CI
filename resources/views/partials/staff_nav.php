<?php
/** @var App\Core\View $v */
// Menu du personnel : entrées filtrées par droit, regroupées par thème. Chaque entrée : [visible, préfixe actif, lien, libellé, icône].
$groups = [
    'Pilotage' => [
        [$v->can('dashboard.direction'), '/direction', '/direction', 'Direction', 'chart'],
    ],
    'Enfants et suivi' => [
        [$v->can('children.view'), '/children', '/children', 'Enfants', 'users'],
        [$v->can('clinical.view') || $v->can('clinical.supervise'), '/care/children', '/care/children', 'Suivi', 'clipboard'],
        [$v->can('sessions.view') || $v->can('sessions.schedule') || $v->can('sessions.manage'), '/care/sessions', '/care/sessions', 'Séances', 'activity'],
        [$v->can('clinical.review'), '/care/review', '/care/review', 'À relire', 'check'],
        [$v->can('assessment.templates.manage'), '/care/templates', '/care/templates', 'Modèles', 'folder'],
        [$v->can('appointments.view') || $v->can('appointments.manage'), '/planning/appointments', '/planning/appointments', 'Rendez-vous', 'calendar'],
        [$v->can('appointments.manage'), '/planning/meetings', '/planning/meetings', 'Réunions parents', 'users'],
        [$v->can('clinical.breakglass.review'), '/care/breakglass', '/care/breakglass', 'Accès exceptionnels', 'shield'],
    ],
    'Scolarité' => [
        [$v->can('timetable.view') || $v->can('timetable.manage'), '/school/groups', '/school/groups', 'Classes', 'building'],
        [$v->can('school.view') || $v->can('school.read_all') || $v->can('school.grade') || $v->can('school.grade_all'), '/school/grades', '/school/grades', 'Notes', 'book'],
        [$v->can('attendance.view') || $v->can('attendance.take'), '/school', '/school/attendance', 'Présences', 'check'],
    ],
    'Services' => [
        [$v->can('coaching.view') || $v->can('coaching.manage'), '/coaching', '/coaching', 'Coaching', 'heart'],
        [$v->can('intervention.view') || $v->can('intervention.manage'), '/interventions', '/interventions', 'Écoles', 'graduation'],
        [$v->can('leisure.view') || $v->can('leisure.manage'), '/leisure', '/leisure', 'Loisirs', 'ball'],
        [$v->can('support.view') || $v->can('support.manage'), '/support', '/support', 'Soutien', 'puzzle'],
        [$v->can('aesh.view'), '/aesh', '/aesh', 'Formation AESH', 'graduation'],
        [$v->can('boarding.view') || $v->can('boarding.manage'), '/boarding', '/boarding', 'Internat', 'bed'],
        [$v->can('subscriptions.view'), '/operations', '/operations/subscriptions', 'Transport et cantine', 'bus'],
    ],
    'Finances' => [
        [$v->can('billing.view') || $v->can('catalog.manage'), '/finance/invoices', '/finance/invoices', 'Factures', 'wallet'],
        [$v->can('billing.view') || $v->can('catalog.manage'), '/finance/catalog', '/finance/catalog', 'Tarifs', 'folder'],
        [$v->can('billing.view') || $v->can('billing.manage'), '/finance/payers', '/finance/payers', 'Payeurs', 'users'],
        [$v->can('billing.manage'), '/finance/boarding', '/finance/boarding', 'Facturation internat', 'bed'],
        [$v->can('payments.view') || $v->can('payments.receive'), '/finance/payments', '/finance/payments', 'Encaissements', 'wallet'],
        [$v->can('expenses.view') || $v->can('expenses.create'), '/finance/expenses', '/finance/expenses', 'Dépenses', 'wallet'],
        [$v->can('suppliers.manage') || $v->can('expenses.view'), '/finance/suppliers', '/finance/suppliers', 'Fournisseurs', 'building'],
        [$v->can('treasury.manage') || $v->can('payments.view'), '/finance/accounts', '/finance/accounts', 'Caisses et comptes', 'wallet'],
        [$v->can('treasury.transfer'), '/finance/transfers', '/finance/transfers', 'Transferts de fonds', 'activity'],
        [$v->can('cash.close'), '/finance/cash-closings', '/finance/cash-closings', 'Clôture caisse', 'lock'],
        [$v->can('reports.finance'), '/finance/reports', '/finance/reports', 'Rapports', 'chart'],
    ],
    'Comptabilité et paie' => [
        [$v->can('acct.view'), '/finance/accounting/entries', '/finance/accounting/entries', 'Comptabilité', 'book'],
        [$v->can('acct.view'), '/finance/accounting/ledger', '/finance/accounting/ledger', 'Grand livre', 'book'],
        [$v->can('acct.view'), '/finance/accounting/trial-balance', '/finance/accounting/trial-balance', 'Balance', 'chart'],
        [$v->can('acct.view'), '/finance/accounting/periods', '/finance/accounting/periods', 'Périodes', 'calendar'],
        [$v->can('hr.view') || $v->can('payroll.prepare') || $v->can('payroll.validate') || $v->can('payroll.pay'), '/hr/contracts', '/hr/contracts', 'Contrats du personnel', 'user'],
        [$v->can('hr.view') || $v->can('payroll.prepare') || $v->can('payroll.validate') || $v->can('payroll.pay'), '/hr/payroll', '/hr/payroll', 'Paie', 'wallet'],
    ],
    'Familles et site' => [
        [$v->can('portal.requests.handle'), '/portal-admin/requests', '/portal-admin/requests', 'Demandes parents', 'mail'],
        [$v->can('portal.messages.staff'), '/portal-admin/messages', '/portal-admin/messages', 'Messages parents', 'chat'],
        [$v->can('whatsapp.view'), '/whatsapp', '/whatsapp', 'WhatsApp', 'phone'],
        [$v->can('site.edit') || $v->can('site.publish') || $v->can('site.requests'), '/site-admin', $v->can('site.requests') && !$v->can('site.edit') ? '/site-admin/requests' : '/site-admin', 'Site public', 'globe'],
    ],
    'Personnel' => [
        [$v->can('leaves.request') || $v->can('leaves.manage'), '/planning/leaves', '/planning/leaves', 'Congés', 'calendar'],
    ],
    'Administration' => [
        [$v->can('admin.antennes.view'), '/admin/antennes', '/admin/antennes', 'Antennes', 'pin'],
        [$v->can('admin.users.view'), '/admin/users', '/admin/users', 'Utilisateurs', 'user'],
        [$v->can('admin.roles.view'), '/admin/roles', '/admin/roles', 'Rôles', 'shield'],
        [$v->can('admin.reference.view'), '/admin/ref', '/admin/ref/school-years', 'Structure', 'settings'],
        [$v->can('audit.logs.view'), '/admin/audit', '/admin/audit', 'Audit', 'eye'],
    ],
];
?>
<?php foreach ($groups as $groupName => $entries): $visible = array_values(array_filter($entries, static fn (array $x): bool => (bool) $x[0])); if ($visible === []) { continue; } ?>
<div class="side-group">
  <div class="side-title"><?= e($groupName) ?></div>
  <ul class="nav flex-column">
  <?php foreach ($visible as [, $prefix, $href, $label, $ico]): ?>
    <li class="nav-item"><a class="side-link<?= $v->active($prefix) ?>" href="<?= e($href) ?>"><?= icon($ico, 18) ?><span><?= e($label) ?></span></a></li>
  <?php endforeach; ?>
  </ul>
</div>
<?php endforeach; ?>
