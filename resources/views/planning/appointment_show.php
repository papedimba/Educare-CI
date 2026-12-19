<a class="btn btn-link ps-0 no-print" href="/planning/appointments">← Rendez-vous</a>
<div class="card mb-3"><div class="card-body">
  <p class="mb-1"><strong><?= e($kinds[$a['kind']] ?? $a['kind']) ?></strong> — <span class="badge text-bg-primary"><?= e($a['status']) ?></span></p>
  <p class="mb-1"><?= e(App\Core\Time::local($a['starts_at'])) ?> → <?= e(substr(App\Core\Time::local($a['ends_at']), 11)) ?> · <?= e($a['room_name'] ?? 'sans salle') ?> · organisé par <?= e($a['organizer']) ?></p>
  <?php if ($a['matricule']): ?><p class="mb-1">Enfant : <?= e($a['matricule']) ?></p><?php endif; ?>
  <p class="mb-1">Participants : <?= e(implode(', ', array_column($a['participants'], 'display_name'))) ?></p>
  <?php if ($a['note'] !== null): ?><p class="mb-0 mt-2" style="white-space:pre-wrap"><?= e($a['note']) ?></p><?php endif; ?>
</div></div>
<?php if ($canCancel): ?><form method="post" action="/planning/appointments/<?= e($a['uuid']) ?>/cancel" data-confirm="Annuler ce rendez-vous ?" class="no-print"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Annuler le rendez-vous</button></form><?php endif; ?>
