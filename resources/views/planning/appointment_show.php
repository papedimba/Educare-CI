<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Fiche de rendez-vous</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<a class="btn btn-link ps-0 no-print" href="/planning/appointments">← Rendez-vous</a>
<div class="card mb-3"><div class="card-body">
  <p class="mb-1"><strong><?= e($kinds[$a['kind']] ?? $a['kind']) ?></strong> — <span class="badge text-bg-primary"><?= e($a['status']) ?></span></p>
  <p class="mb-1"><?= e(fr_dt($a['starts_at'])) ?> → <?= e(fr_hm($a['ends_at'])) ?> · <?= e($a['room_name'] ?? 'sans salle') ?> · organisé par <?= e($a['organizer']) ?></p>
  <?php if ($a['matricule']): ?><p class="mb-1">Enfant : <?= e($a['matricule']) ?></p><?php endif; ?>
  <p class="mb-1">Participants : <?= e(implode(', ', array_column($a['participants'], 'display_name'))) ?></p>
  <?php if ($a['note'] !== null): ?><p class="mb-0 mt-2 pre-wrap"><?= e($a['note']) ?></p><?php endif; ?>
</div></div>
<?php if ($canCancel): ?><form method="post" action="/planning/appointments/<?= e($a['uuid']) ?>/cancel" data-confirm="Annuler ce rendez-vous ?" class="no-print"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Annuler le rendez-vous</button></form><?php endif; ?>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
