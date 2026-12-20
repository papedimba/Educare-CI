<?php if ($events === []): ?>
  <div class="alert alert-light border">Votre enfant n'est inscrit à aucun événement de loisirs.</div>
<?php endif; ?>
<?php foreach ($events as $x): ?>
  <div class="card mb-3"><div class="card-header"><?= e($x['title']) ?> · <?= e($kinds[$x['kind']] ?? $x['kind']) ?><?= $x['event_status'] === 'ANNULE' ? ' — annulé' : '' ?></div><div class="card-body">
    <div><?= e($x['event_date'] . ' · ' . substr((string) $x['start_time'], 0, 5) . '–' . substr((string) $x['end_time'], 0, 5)) ?><?= $x['location'] ? ' · ' . e($x['location']) : '' ?></div>
    <?php if ($x['description']): ?><div class="pre-wrap small"><?= e($x['description']) ?></div><?php endif; ?>
    <div class="mt-2"><?php if ((int) $x['needs_authorization'] === 1): ?><span class="badge text-bg-<?= $x['authorization_status'] === 'OBTENUE' ? 'success' : 'warning' ?>">Autorisation : <?= e($authLabels[$x['authorization_status']] ?? $x['authorization_status']) ?></span><?php endif; ?>
    <?php if ($x['attendance']): ?><span class="badge text-bg-secondary"><?= e($attLabels[$x['attendance']] ?? $x['attendance']) ?></span><?php endif; ?></div>
    <?php if ((int) $x['needs_authorization'] === 1 && $x['authorization_status'] === 'EN_ATTENTE' && $x['event_status'] === 'PLANIFIE'): ?><div class="small text-muted mt-1">Merci de confirmer votre autorisation auprès de l'établissement.</div><?php endif; ?>
  </div></div>
<?php endforeach; ?>
