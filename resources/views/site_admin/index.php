<?php /** @var App\Core\View $v */
$st = ['BROUILLON' => 'Brouillon', 'PUBLIE' => 'Publié', 'ARCHIVE' => 'Archivé'];
?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin/pages">Pages</a>
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin/media">Images</a>
  <?php if ($v->can('site.manage')): ?><a class="btn btn-outline-secondary btn-sm" href="/site-admin/menu">Menu</a><?php endif; ?>
  <?php if ($v->can('site.requests')): ?><a class="btn btn-outline-secondary btn-sm" href="/site-admin/requests">Demandes reçues</a><?php endif; ?>
  <?php if ($v->can('site.manage')): ?><a class="btn btn-outline-secondary btn-sm" href="/site-admin/settings">Réglages</a><?php endif; ?>
  <span class="badge text-bg-<?= $enabled ? 'success' : 'secondary' ?> align-self-center"><?= $enabled ? 'Site en ligne' : 'Site désactivé' ?></span>
</div>
<p class="small text-muted"><?= $history ? 'Les anciennes versions (« Archivé ») ne sont plus visibles sur le site. <a href="/site-admin">Masquer l\'historique</a>' : 'Seuls les contenus en ligne et les brouillons sont affichés. <a href="/site-admin?historique=1">Voir l\'historique</a>' ?></p>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Type</th><th>Titre</th><th>Statut</th><th>Auteur</th><th>Publié le</th><th></th></tr></thead><tbody>
  <?php foreach ($items as $x): ?>
    <tr><td><?= e($x['kind'] === 'PAGE' ? 'Page : ' . ($pages[$x['slug']] ?? $x['slug']) : 'Actualité') ?></td><td><?= e($x['title']) ?></td><td><?= e($st[$x['status']] ?? $x['status']) ?></td><td><?= e($x['author']) ?></td><td><?= e((string) (fr_dt($x['published_at']) ?? '—')) ?></td><td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="/site-admin/contents/<?= e($x['uuid']) ?>">Ouvrir</a></td></tr>
  <?php endforeach; ?>
  <?php if ($items === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun contenu.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canEdit): ?>
<div class="card no-print"><div class="card-header">Nouveau contenu</div><div class="card-body">
<form method="post" action="/site-admin/contents" enctype="multipart/form-data" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="kind">Type</label><select class="form-select" id="kind" name="kind"><option value="NEWS">Actualité</option><?php foreach ($pages as $slug => $l): ?><option value="PAGE:<?= e($slug) ?>">Page : <?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-5"><label class="form-label" for="title">Titre</label><input class="form-control" id="title" name="title" maxlength="150" required></div>
  <div class="col-md-4"><label class="form-label" for="summary">Résumé (actualités, facultatif)</label><input class="form-control" id="summary" name="summary" maxlength="300"></div>
  <div class="col-12"><div class="form-label">Image (couverture d'une actualité, ou bandeau d'une page)</div><?php [$psId, $psName, $psSelected, $psDefault, $psDisabled, $psUpload] = ['cover', 'cover', '', 'Aucune image', false, 'cover']; require __DIR__ . '/_photo_select.php'; ?></div>
  <div class="col-12"><label class="form-label" for="body">Texte</label><textarea data-wysiwyg aria-label="Texte" class="form-control" id="body" name="body" rows="8" maxlength="20000" required></textarea><div class="form-text">Mise en forme avec la barre d'outils. Ne mentionnez aucun nom ni photo d'enfant dans un contenu public.</div></div>
  <div class="col-12"><button class="btn btn-ec" type="submit" name="action" value="publish">Publier</button> <button class="btn btn-outline-secondary" type="submit" name="action" value="draft">Enregistrer en brouillon</button></div>
</form></div></div>
<?php endif; ?>
<?php require __DIR__ . '/_editor_data.php'; ?>
