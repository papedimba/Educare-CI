<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($kinds[$req['kind']] ?? $req['kind']) ?></strong> — <?= e($req['subject']) ?></div>
  <div class="small text-muted">Enfant : <a href="/children/<?= e($req['child_uuid']) ?>"><?= e($req['matricule'] . ' ' . $req['last_name'] . ' ' . $req['first_name']) ?></a> · Parent : <?= e($req['g_last'] . ' ' . $req['g_first']) ?> (<?= e($req['phone']) ?>) · <?= e(fr_dt($req['created_at'])) ?></div>
  <?php if ($req['preferred_at']): ?><div class="small">Créneau souhaité : <?= e(fr_dt($req['preferred_at'])) ?></div><?php endif; ?>
  <div class="mt-2 pre-wrap"><?= e($req['message']) ?></div>
</div></div>
<?php if ($req['kind'] === 'FRATRIE'): ?><div class="alert alert-info small">Après examen : créez la fiche dans <a href="/children">Enfants</a>, puis sur cette fiche utilisez « Lier un responsable existant (fratrie) » avec <?= e($req['g_last'] . ' ' . $req['g_first']) ?>. Ne créez pas un nouveau responsable.</div><?php endif; ?>
<?php if (!in_array($req['status'], ['TRAITEE', 'REFUSEE'], true)): ?>
<form method="post" action="/portal-admin/requests/<?= e($req['uuid']) ?>" class="col-lg-8"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <div class="mb-2"><label class="form-label" for="status">Nouveau statut</label><select class="form-select" id="status" name="status"><?php foreach (['EN_COURS', 'TRAITEE', 'REFUSEE'] as $k): ?><option value="<?= e($k) ?>"><?= e($statuses[$k]) ?></option><?php endforeach; ?></select></div>
  <div class="mb-2"><label class="form-label" for="response">Réponse au parent (obligatoire pour clore)</label><textarea class="form-control" id="response" name="response" rows="4" maxlength="2000"></textarea></div>
  <button class="btn btn-primary" type="submit">Enregistrer</button></form>
<?php else: ?>
  <div class="alert alert-secondary">Demande close : <?= e($statuses[$req['status']]) ?>.<?php if ($req['response'] !== ''): ?><div class="mt-1 pre-wrap"><?= e($req['response']) ?></div><?php endif; ?></div>
<?php endif; ?>
