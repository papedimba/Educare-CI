<?php /** @var App\Core\View $v */ ?>
<form method="get" action="/aesh/candidates" class="d-flex gap-2 mb-3 no-print"><input class="form-control w-auto" name="q" value="<?= e($q) ?>" placeholder="Nom ou prénom" aria-label="Recherche"><button class="btn btn-outline-secondary" type="submit">Rechercher</button></form>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Nom</th><th>Téléphone</th><th>E-mail</th><th>Antenne</th></tr></thead><tbody>
  <?php foreach ($rows as $c): ?><tr><td><?= e($c['last_name'] . ' ' . $c['first_name']) ?></td><td><?= e($c['phone']) ?></td><td><?= e((string) ($c['email'] ?? '—')) ?></td><td><?= e($c['antenne_name']) ?></td></tr><?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun candidat.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print"><div class="card-header">Nouveau candidat</div><div class="card-body">
<form method="post" action="/aesh/candidates" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-4"><label class="form-label" for="antenne">Antenne</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="last_name">Nom</label><input class="form-control" id="last_name" name="last_name" maxlength="80" required></div>
  <div class="col-md-4"><label class="form-label" for="first_name">Prénom</label><input class="form-control" id="first_name" name="first_name" maxlength="80" required></div>
  <div class="col-md-3"><label class="form-label" for="phone">Téléphone</label><input class="form-control" id="phone" name="phone" required></div>
  <div class="col-md-5"><label class="form-label" for="email">E-mail</label><input class="form-control" type="email" id="email" name="email"></div>
  <div class="col-md-4"><label class="form-label" for="birth_date">Date de naissance</label><input class="form-control" type="date" id="birth_date" name="birth_date"></div>
  <div class="col-12"><label class="form-label" for="notes">Notes de sélection (chiffrées)</label><textarea class="form-control" id="notes" name="notes" rows="2" maxlength="2000"></textarea></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Enregistrer</button></div>
</form></div></div>
<?php endif; ?>
