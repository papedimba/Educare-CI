<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print"><a class="btn btn-outline-secondary btn-sm" href="/site-admin/pages">← Pages</a></div>
<p class="small text-muted">Adresse : <code><?= $p['slug'] === 'accueil' ? '/site' : '/site/pages/' . e($p['slug']) ?></code><?= (int) $p['is_system'] === 1 ? ' · page du socle (ne peut pas être retirée)' : '' ?></p>
<form method="post" action="/site-admin/pages/<?= e($p['uuid']) ?>" class="row g-3 mb-4"><?= $v->csrfField() ?>
  <div class="col-md-6"><label class="form-label" for="label">Titre de la page</label><input class="form-control" id="label" name="label" maxlength="100" value="<?= e($p['label']) ?>" required<?= $canEdit ? '' : ' disabled' ?>></div>
  <div class="col-md-6"><label class="form-label" for="photo">Photo du bandeau</label><select class="form-select" id="photo" name="photo"<?= $canEdit ? '' : ' disabled' ?>><option value="">Photo par défaut (façade)</option><optgroup label="Bibliothèque"><?php foreach ($photos as $k => $ph): ?><option value="<?= e($k) ?>"<?= $p['banner_photo'] === $k ? ' selected' : '' ?>><?= e($ph[0]) ?></option><?php endforeach; ?></optgroup><?php if ($media !== []): ?><optgroup label="Images téléversées"><?php foreach ($media as $m): ?><option value="media:<?= e($m['uuid']) ?>"<?= $p['banner_photo'] === 'media:' . $m['uuid'] ? ' selected' : '' ?>><?= e($m['title']) ?></option><?php endforeach; ?></optgroup><?php endif; ?></select></div>
  <div class="col-12"><label class="form-label" for="intro">Phrase d'introduction</label><input class="form-control" id="intro" name="intro" maxlength="200" value="<?= e((string) $p['banner_intro']) ?>"<?= $canEdit ? '' : ' disabled' ?>></div>
  <?php if ($canEdit): ?><div class="col-12"><button class="btn btn-ec" type="submit">Enregistrer</button></div><?php endif; ?>
</form>
<?php if ($canManage && (int) $p['is_system'] === 0): ?>
<div class="card border-danger no-print"><div class="card-body">
  <h2 class="h6">Retirer cette page</h2>
  <p class="small mb-2">La page disparaît des listes et du menu ; son adresse reste réservée. Si elle est publiée, archivez d'abord son contenu publié.</p>
  <form method="post" action="/site-admin/pages/<?= e($p['uuid']) ?>/retire"><?= $v->csrfField() ?><button class="btn btn-outline-danger btn-sm" type="submit">Retirer la page</button></form>
</div></div>
<?php endif; ?>
