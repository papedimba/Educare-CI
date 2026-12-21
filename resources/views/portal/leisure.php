<?php /** @var App\Core\View $v */ $base = '/portal/children/' . $link['uuid']; ?>
<?php if ($events === []): ?>
  <div class="alert alert-light border">Votre enfant n'est inscrit à aucun événement de loisirs.</div>
<?php endif; ?>
<?php foreach ($events as $x): ?>
  <div class="card mb-3"><div class="card-header"><?= e($x['title']) ?> · <?= e($kinds[$x['kind']] ?? $x['kind']) ?><?= $x['event_status'] === 'ANNULE' ? ' — annulé' : '' ?></div><div class="card-body">
    <div><?= e(fr_day($x['event_date']) . ' · ' . substr((string) $x['start_time'], 0, 5) . '–' . substr((string) $x['end_time'], 0, 5)) ?><?= $x['location'] ? ' · ' . e($x['location']) : '' ?><?= (int) $x['fee'] > 0 ? ' · ' . e(number_format((int) $x['fee'], 0, ',', ' ') . ' FCFA') : '' ?></div>
    <?php if ($x['description']): ?><div class="pre-wrap small"><?= e($x['description']) ?></div><?php endif; ?>
    <div class="mt-2"><?php if ((int) $x['needs_authorization'] === 1): ?><span class="badge text-bg-<?= $x['authorization_status'] === 'OBTENUE' ? 'success' : 'warning' ?>">Autorisation : <?= e($authLabels[$x['authorization_status']] ?? $x['authorization_status']) ?></span><?php endif; ?>
    <?php if ($x['attendance']): ?><span class="badge text-bg-secondary"><?= e($attLabels[$x['attendance']] ?? $x['attendance']) ?></span><?php endif; ?></div>
    <?php if ((int) $x['needs_authorization'] === 1 && $x['authorization_status'] === 'EN_ATTENTE' && $x['event_status'] === 'PLANIFIE'): ?><div class="small text-muted mt-1">Merci de confirmer votre autorisation auprès de l'établissement.</div><?php endif; ?>
    <?php if ($canRegister && $x['event_status'] === 'PLANIFIE' && $x['event_date'] >= gmdate('Y-m-d') && $x['invoice_id'] === null && !$x['attendance']): ?>
      <form method="post" action="<?= e($base) ?>/leisure/<?= e($x['registration_uuid']) ?>/cancel" class="mt-2"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler l'inscription</button></form>
    <?php endif; ?>
  </div></div>
<?php endforeach; ?>
<?php if ($canRegister): ?>
  <h2 class="h5 mt-4">Événements ouverts aux inscriptions</h2>
  <p class="small text-muted">En inscrivant votre enfant, vous donnez l'autorisation parentale pour cet événement.</p>
  <?php foreach ($open as $x): ?>
    <div class="card mb-2"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><strong><?= e($x['title']) ?></strong> · <?= e($kinds[$x['kind']] ?? $x['kind']) ?><br><span class="small"><?= e(fr_day($x['event_date']) . ' · ' . substr((string) $x['start_time'], 0, 5) . '–' . substr((string) $x['end_time'], 0, 5)) ?><?= $x['location'] ? ' · ' . e($x['location']) : '' ?> · <?= e((int) $x['fee'] > 0 ? number_format((int) $x['fee'], 0, ',', ' ') . ' FCFA' : 'Gratuit') ?></span></div>
      <form method="post" action="<?= e($base) ?>/leisure/<?= e($x['uuid']) ?>/register"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Inscrire mon enfant</button></form>
    </div></div>
  <?php endforeach; ?>
  <?php if ($open === []): ?><div class="alert alert-light border">Aucun événement ouvert aux inscriptions pour le moment.</div><?php endif; ?>
<?php endif; ?>
