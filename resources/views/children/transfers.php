<?php if ($v->can('children.transfer.approve')): ?>
<h2 class="h5">Demandes à traiter (antenne d'accueil)</h2>
<div class="table-responsive mb-4"><table class="table align-middle">
  <thead><tr><th>Enfant</th><th>De</th><th>Vers</th><th>Motif</th><th>Demandeur</th><th></th></tr></thead><tbody>
  <?php foreach ($incoming as $t): ?>
    <tr><td><?= e($t['matricule'] . ' — ' . $t['last_name'] . ' ' . $t['first_name']) ?></td><td><?= e($t['from_name']) ?></td><td><?= e($t['to_name']) ?></td>
      <td><?= e($t['reason']) ?></td><td><?= e($t['requester']) ?></td>
      <td>
        <?php if ((int) $t['requested_by'] === $me): ?><span class="text-muted small">Vous êtes le demandeur</span>
        <?php else: ?>
        <form method="post" action="/children/transfers/<?= e($t['uuid']) ?>/approve" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-sm btn-success" type="submit">Approuver</button></form>
        <form method="post" action="/children/transfers/<?= e($t['uuid']) ?>/reject" class="d-inline"><?= $v->csrfField() ?>
          <input class="form-control form-control-sm d-inline w-auto" name="note" placeholder="Motif du refus" required maxlength="500" aria-label="Motif du refus">
          <button class="btn btn-sm btn-outline-danger" type="submit">Refuser</button></form>
        <?php endif; ?>
      </td></tr>
  <?php endforeach; ?>
  <?php if ($incoming === []): ?><tr><td colspan="6" class="text-center text-muted">Aucune demande.</td></tr><?php endif; ?>
</tbody></table></div>
<?php endif; ?>
<?php if ($v->can('children.transfer.request')): ?>
<h2 class="h5">Demandes envoyées en attente</h2>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Enfant</th><th>De</th><th>Vers</th><th>Motif</th><th></th></tr></thead><tbody>
  <?php foreach ($outgoing as $t): ?>
    <tr><td><?= e($t['matricule'] . ' — ' . $t['last_name'] . ' ' . $t['first_name']) ?></td><td><?= e($t['from_name']) ?></td><td><?= e($t['to_name']) ?></td><td><?= e($t['reason']) ?></td>
      <td><form method="post" action="/children/transfers/<?= e($t['uuid']) ?>/cancel"><?= $v->csrfField() ?><input type="hidden" name="note" value="Annulée par le demandeur"><button class="btn btn-sm btn-outline-secondary" type="submit">Annuler</button></form></td></tr>
  <?php endforeach; ?>
  <?php if ($outgoing === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune demande.</td></tr><?php endif; ?>
</tbody></table></div>
<?php endif; ?>
<a class="btn btn-link" href="/children">← Retour aux enfants</a>
