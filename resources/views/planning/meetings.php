<?php $f = static fn (string $k): string => (string) ($in[$k] ?? ''); $inv = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<p class="text-muted">Une réunion pour toute une antenne, ou pour une classe. Chaque famille concernée la voit dans son Espace Parents et répond ; aucune famille ne voit les autres.</p>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Date</th><th>Réunion</th><th>Public</th><th>Viendront</th><th>Ne viendront pas</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $m): ?>
    <tr><td class="text-nowrap"><?= e(fr_dt($m['starts_at'])) ?></td><td><?= e($m['title']) ?></td><td><?= e($m['group_name'] ?? $m['antenne']) ?></td>
      <td><?= e((string) $m['yes_count']) ?></td><td><?= e((string) $m['no_count']) ?></td>
      <td><span class="badge text-bg-<?= $m['status'] === 'PLANIFIEE' ? 'primary' : 'secondary' ?>"><?= e($m['status'] === 'PLANIFIEE' ? 'Planifiée' : 'Annulée') ?></span></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/planning/meetings/<?= e($m['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted">Aucune réunion.</td></tr><?php endif; ?>
</tbody></table></div>
<h2 class="h5 mt-4">Nouvelle réunion</h2>
<form method="post" action="/planning/meetings" class="row g-3 col-lg-8"><?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="col-12"><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div></div><?php endif; ?>
  <div class="col-md-6"><label class="form-label" for="antenne">Antenne</label><select class="form-select<?= $inv('antenne') ?>" id="antenne" name="antenne"><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $f('antenne') === $a['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="group">Public</label><select class="form-select<?= $inv('group') ?>" id="group" name="group"><option value="">Tous les parents de l'antenne</option><?php foreach ($groups as $g): ?><option value="<?= e($g['uuid']) ?>"<?= $f('group') === $g['uuid'] ? ' selected' : '' ?>><?= e($g['name'] . ' (' . $g['antenne'] . ')') ?></option><?php endforeach; ?></select></div>
  <div class="col-12"><label class="form-label" for="title">Titre</label><input class="form-control<?= $inv('title') ?>" id="title" name="title" maxlength="150" value="<?= e($f('title')) ?>" required></div>
  <div class="col-md-6"><label class="form-label" for="starts_at">Début</label><input class="form-control<?= $inv('starts_at') ?>" type="datetime-local" id="starts_at" name="starts_at" value="<?= e($f('starts_at')) ?>" required></div>
  <div class="col-md-6"><label class="form-label" for="ends_at">Fin</label><input class="form-control<?= $inv('starts_at') ?>" type="datetime-local" id="ends_at" name="ends_at" value="<?= e($f('ends_at')) ?>" required></div>
  <div class="col-12"><label class="form-label" for="location">Lieu</label><input class="form-control" id="location" name="location" maxlength="150" value="<?= e($f('location')) ?>"></div>
  <div class="col-12"><label class="form-label" for="description">Message aux parents (aucun nom d'enfant ni information de santé)</label><textarea class="form-control<?= $inv('description') ?>" id="description" name="description" rows="3" maxlength="1000"><?= e($f('description')) ?></textarea></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Planifier et prévenir les parents</button></div>
</form>
