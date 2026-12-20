<section class="welcome mb-4"><h2>Espace <span>Parents</span></h2><p>Suivi, échanges et accompagnement de mon (mes) enfant(s).</p></section>
<?php if (!$mfa): ?><div class="alert alert-info">Pour mieux protéger les informations de votre enfant, nous vous recommandons d'activer la double authentification. <a href="/mfa/setup">Activer</a></div><?php endif; ?>
<?php if ($children === []): ?><div class="alert alert-warning">Aucun enfant n'est actuellement rattaché à votre compte. Contactez le secrétariat.</div><?php endif; ?>
<div class="row g-3 mb-4">
<?php foreach ($children as $c): ?>
  <div class="col-md-6"><div class="card h-100 child-card"><div class="card-body">
    <h2 class="h6"><a href="/portal/children/<?= e($c['uuid']) ?>"><?= e($c['first_name'] . ' ' . $c['last_name']) ?></a></h2>
    <div class="small text-muted">Matricule <?= e($c['matricule']) ?></div>
    <?php if ($c['restriction_note']): ?><div class="small text-danger mt-1">Votre accès est limité par l'établissement.</div><?php endif; ?>
  </div></div></div>
<?php endforeach; ?>
</div>
<div class="d-flex justify-content-between align-items-center"><h2 class="h6 mb-2">Notifications<?= $unread > 0 ? ' <span class="badge text-bg-primary">' . (int) $unread . '</span>' : '' ?></h2>
  <?php if ($unread > 0): ?><form method="post" action="/portal/notifications/read" class="m-0"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Tout marquer lu</button></form><?php endif; ?></div>
<ul class="list-group">
<?php foreach ($notifications as $n): ?>
  <li class="list-group-item<?= $n['read_at'] === null ? ' fw-semibold' : '' ?>">
    <?php if ($n['link']): ?><a href="<?= e($n['link']) ?>"><?= e($n['subject']) ?></a><?php else: ?><?= e($n['subject']) ?><?php endif; ?>
    <div class="small text-muted"><?= e($n['body']) ?> · <?= e(App\Core\Time::local($n['created_at'])) ?></div>
  </li>
<?php endforeach; ?>
<?php if ($notifications === []): ?><li class="list-group-item text-muted">Aucune notification.</li><?php endif; ?>
</ul>
