<?php if ($groups === []): ?>
  <div class="alert alert-light border">Votre enfant ne suit aucun atelier de soutien scolaire.</div>
<?php endif; ?>
<?php foreach ($groups as $g): ?>
  <div class="card mb-3"><div class="card-header"><?= e($g['name'] . ' · ' . $g['subject']) ?><?= $g['status'] === 'SORTI' ? ' (terminé le ' . e((string) $g['end_date']) . ')' : '' ?></div><div class="card-body">
    <h2 class="h6">Objectifs partagés par l'équipe</h2>
    <ul><?php foreach ($g['objectives'] as $o): ?><li><?= e($o['text']) ?> — <em><?= e($objLabels[$o['status']] ?? $o['status']) ?></em></li><?php endforeach; ?><?= $g['objectives'] === [] ? '<li class="text-muted">Rien de partagé pour le moment.</li>' : '' ?></ul>
    <h2 class="h6">Présences (90 jours)</h2>
    <p><?php foreach ($g['attendance'] as $a): ?><span class="badge text-bg-<?= $a['status'] === 'PRESENT' ? 'success' : 'secondary' ?> me-1"><?= e(fr_day($a['session_date']) . ' ' . ($attLabels[$a['status']] ?? $a['status'])) ?></span><?php endforeach; ?><?= $g['attendance'] === [] ? '<span class="text-muted">Aucune.</span>' : '' ?></p>
  </div></div>
<?php endforeach; ?>
