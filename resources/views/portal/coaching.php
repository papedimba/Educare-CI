<?php /** @var App\Core\View $v */ $base = '/portal/children/' . $link['uuid']; ?>
<?php if ($canView): ?>
  <h2 class="h5">Comptes rendus d'accompagnement partagés</h2>
  <?php foreach ($notes as $n): ?>
    <div class="card mb-2"><div class="card-body"><div class="small text-muted"><?= e(fr_day($n['note_date'])) ?></div><div class="pre-wrap"><?= e($n['content']) ?></div></div></div>
  <?php endforeach; ?>
  <?php if ($notes === []): ?><div class="alert alert-light border">Rien de partagé pour le moment.</div><?php endif; ?>
<?php endif; ?>
<?php if ($canRegister): ?>
  <h2 class="h5 mt-4">Mes formations parentales</h2>
  <?php foreach ($mine as $x): ?>
    <div class="card mb-2"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><strong><?= e($x['title']) ?></strong><?= $x['workshop_status'] === 'ANNULE' ? ' — annulée' : '' ?><br><span class="small"><?= e(fr_day($x['workshop_date']) . ' · ' . substr((string) $x['start_time'], 0, 5) . '–' . substr((string) $x['end_time'], 0, 5)) ?><?= $x['location'] ? ' · ' . e($x['location']) : '' ?> · <?= e((int) $x['fee'] > 0 ? number_format((int) $x['fee'], 0, ',', ' ') . ' FCFA' : 'Gratuit') ?><?php if ($x['connection_url'] && $x['workshop_status'] === 'PLANIFIE'): ?> · <a href="<?= e($x['connection_url']) ?>" target="_blank" rel="noopener noreferrer">Lien de connexion</a><?php endif; ?></span></div>
      <?php if ($x['workshop_date'] >= gmdate('Y-m-d') && $x['attendance'] === null): ?><form method="post" action="<?= e($base) ?>/coaching/<?= e($x['registration_uuid']) ?>/cancel"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler</button></form><?php endif; ?>
    </div></div>
  <?php endforeach; ?>
  <?php if ($mine === []): ?><div class="alert alert-light border">Vous n'êtes inscrit(e) à aucune formation.</div><?php endif; ?>
  <h2 class="h5 mt-4">Formations ouvertes aux inscriptions</h2>
  <?php foreach ($open as $x): ?>
    <div class="card mb-2"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div><strong><?= e($x['title']) ?></strong><?= $x['theme'] ? ' · ' . e($x['theme']) : '' ?><br><span class="small"><?= e(fr_day($x['workshop_date']) . ' · ' . substr((string) $x['start_time'], 0, 5) . '–' . substr((string) $x['end_time'], 0, 5)) ?><?= $x['location'] ? ' · ' . e($x['location']) : '' ?> · <?= e((int) $x['fee'] > 0 ? number_format((int) $x['fee'], 0, ',', ' ') . ' FCFA' : 'Gratuit') ?></span></div>
      <form method="post" action="<?= e($base) ?>/coaching/<?= e($x['uuid']) ?>/register"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">M'inscrire</button></form>
    </div></div>
  <?php endforeach; ?>
  <?php if ($open === []): ?><div class="alert alert-light border">Aucune formation ouverte pour le moment.</div><?php endif; ?>
<?php endif; ?>
