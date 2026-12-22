<?php
$yes = count(array_filter($m['families'], static fn (array $x): bool => $x['response'] === 'OUI'));
$no = count(array_filter($m['families'], static fn (array $x): bool => $x['response'] === 'NON'));
$noAccount = count(array_filter($m['families'], static fn (array $x): bool => $x['user_id'] === null));
?>
<p><a href="/planning/meetings">← Toutes les réunions</a></p>
<h2 class="h4"><?= e($m['title']) ?><?php if ($m['status'] === 'ANNULEE'): ?> <span class="badge text-bg-secondary">Annulée</span><?php endif; ?></h2>
<p><?= e(fr_dt($m['starts_at'])) ?> – <?= e(fr_hm($m['ends_at'])) ?><?= $m['location'] !== '' ? ' · ' . e($m['location']) : '' ?> · <?= e($m['group_name'] ?? ('Tous les parents — ' . $m['antenne'])) ?></p>
<?php if ($m['description'] !== ''): ?><p><?= nl2br(e($m['description'])) ?></p><?php endif; ?>
<p><strong><?= e((string) $yes) ?></strong> viendront · <strong><?= e((string) $no) ?></strong> ne viendront pas · <strong><?= e((string) (count($m['families']) - $yes - $no)) ?></strong> sans réponse.
  <?php if ($noAccount > 0): ?><br><span class="text-danger"><?= e((string) $noAccount) ?> responsable(s) sans compte Espace Parents : à prévenir autrement.</span><?php endif; ?></p>
<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Responsable</th><th>Réponse</th></tr></thead><tbody>
<?php foreach ($m['families'] as $x): ?>
  <tr><td><?= e(trim($x['last_name'] . ' ' . $x['first_name'])) ?></td><td><?= e($x['response'] === null ? ($x['user_id'] === null ? 'Sans compte' : '—') : $responses[$x['response']]) ?></td></tr>
<?php endforeach; ?>
<?php if ($m['families'] === []): ?><tr><td colspan="2" class="text-muted">Aucun responsable concerné.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($m['status'] === 'PLANIFIEE' && $m['starts_at'] > gmdate('Y-m-d H:i:s')): ?>
<form method="post" action="/planning/meetings/<?= e($m['uuid']) ?>/cancel"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Annuler la réunion et prévenir les parents</button></form>
<?php endif; ?>
