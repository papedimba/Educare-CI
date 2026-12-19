<?php $base = '/portal/children/' . $link['uuid']; ?>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($link['first_name'] . ' ' . $link['last_name']) ?></strong> · matricule <?= e($link['matricule']) ?></div>
  <div class="small text-muted">Votre lien : <?= e(App\Services\GuardianService::RELATIONSHIPS[$link['relationship']] ?? $link['relationship']) ?></div>
  <?php if ($link['restriction_note']): ?><div class="alert alert-warning mt-2 mb-0 small">Certaines informations ne vous sont pas accessibles sur décision de l'établissement.</div><?php endif; ?>
</div></div>
<?php if ($link['perms']['portal.messages.use'] && $summary['unread'] > 0): ?><div class="alert alert-primary"><a href="<?= e($base) ?>/messages"><?= (int) $summary['unread'] ?> message(s) non lu(s)</a></div><?php endif; ?>
<p class="text-muted small">Utilisez les boutons ci-dessus pour consulter les informations que l'établissement a rendues accessibles pour vous.</p>
