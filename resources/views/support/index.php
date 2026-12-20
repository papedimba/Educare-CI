<?php /** @var App\Core\View $v */ ?>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Atelier</th><th>Matière</th><th>Année</th><th>Antenne</th><th>Enfants</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $g): ?>
    <tr><td><?= e($g['name']) ?></td><td><?= e($g['subject']) ?></td><td><?= e($g['year_label']) ?></td><td><?= e($g['antenne_name']) ?></td><td><?= e($g['members'] . ' / ' . $g['capacity']) ?></td><td><?= e($g['status'] === 'ACTIF' ? 'Actif' : 'Clos') ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/support/groups/<?= e($g['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="7" class="text-center text-muted">Aucun atelier.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print"><div class="card-header">Nouvel atelier de soutien</div><div class="card-body">
<form method="post" action="/support/groups" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="school_year">Année scolaire</label><select class="form-select" id="school_year" name="school_year" required><?php foreach ($years as $y): ?><option value="<?= e($y['uuid']) ?>"<?= (int) $y['is_current'] === 1 ? ' selected' : '' ?>><?= e($y['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="name">Nom</label><input class="form-control" id="name" name="name" maxlength="120" required></div>
  <div class="col-md-2"><label class="form-label" for="subject">Matière</label><input class="form-control" id="subject" name="subject" maxlength="80" required></div>
  <div class="col-md-1"><label class="form-label" for="capacity">Places</label><input class="form-control" type="number" min="1" max="60" id="capacity" name="capacity" required></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Créer</button></div>
</form></div></div>
<?php endif; ?>
