<?php /** @var App\Core\View $v */ ?>
<form method="get" action="/boarding/admit" class="d-flex gap-2 mb-3">
  <input class="form-control" type="search" name="q" value="<?= e($q) ?>" placeholder="Nom, prénom ou matricule (2 lettres min.)" aria-label="Rechercher un enfant inscrit" maxlength="60">
  <button class="btn btn-outline-secondary" type="submit">Rechercher</button>
</form>
<?php if ($errors !== []): ?><div class="alert alert-danger"><?= e(implode(' ', array_values($errors))) ?></div><?php endif; ?>
<?php if ($candidates !== []): ?>
<form method="post" action="/boarding/admissions" class="col-lg-7"><?= $v->csrfField() ?>
  <div class="mb-3"><label class="form-label" for="child">Enfant</label>
    <select class="form-select" id="child" name="child" required><?php foreach ($candidates as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' · ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="mb-3"><label class="form-label" for="start_date">Date d'entrée</label><input class="form-control" type="date" id="start_date" name="start_date" value="<?= e((string) ($in['start_date'] ?? '')) ?>" required></div>
  <div class="mb-3"><label class="form-label" for="notes">Notes d'admission (chiffrées)</label><textarea class="form-control" id="notes" name="notes" rows="3" maxlength="1000"><?= e((string) ($in['notes'] ?? '')) ?></textarea>
    <div class="form-text">Organisation, consignes de la famille. Les informations de santé relèvent du suivi de santé, pas de ce champ.</div></div>
  <button class="btn btn-ec" type="submit">Admettre</button> <a class="btn btn-link" href="/boarding">Annuler</a>
</form>
<?php elseif ($q !== ''): ?><p class="text-muted">Aucun enfant inscrit disponible pour cette recherche (déjà admis, non inscrit ou hors de votre périmètre).</p><?php endif; ?>
