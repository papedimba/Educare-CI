<?php /** @var App\Core\View $v */
$st = ['BROUILLON' => 'Brouillon', 'PUBLIE' => 'Publié', 'ARCHIVE' => 'Archivé'];
?>
<p><a href="/site-admin" class="small">← Contenus</a></p>
<div class="small text-muted mb-2"><?= e($c['kind'] === 'PAGE' ? 'Page : ' . ($pages[$c['slug']] ?? $c['slug']) : 'Actualité') ?> · <?= e($st[$c['status']] ?? $c['status']) ?> · auteur : <?= e($c['author']) ?><?= $c['publisher'] ? ' · publié par : ' . e($c['publisher']) . ' le ' . e((string) $c['published_at']) : '' ?></div>
<?php if ($canEdit): ?>
<form method="post" action="/site-admin/contents/<?= e($c['uuid']) ?>" enctype="multipart/form-data" class="row g-2 mb-3"><?= $v->csrfField() ?>
  <div class="col-md-6"><label class="form-label" for="title">Titre</label><input class="form-control" id="title" name="title" maxlength="150" value="<?= e($c['title']) ?>" required></div>
  <div class="col-md-6"><label class="form-label" for="summary">Résumé (facultatif)</label><input class="form-control" id="summary" name="summary" maxlength="300" value="<?= e((string) $c['summary']) ?>"></div>
  <?php if ($c['kind'] === 'NEWS' || $pageInfo !== null): ?><div class="col-12"><div class="form-label"><?= $pageInfo === null ? 'Image de couverture' : 'Photo du bandeau de la page' ?></div><?php [$psId, $psName, $psSelected, $psDefault, $psDisabled, $psUpload] = ['cover', 'cover', (string) ($pageInfo === null ? $c['cover_photo'] : $pageInfo['banner_photo']), $pageInfo === null ? 'Aucune image' : 'Photo par défaut (façade)', false, 'cover']; require __DIR__ . '/_photo_select.php'; ?><?php if ($pageInfo !== null): ?><div class="form-text">La nouvelle photo apparaît sur la page dès l'enregistrement.</div><?php endif; ?></div>
  <?php elseif ($c['slug'] === 'accueil'): ?><div class="col-12 form-text">Les photos de l'accueil se changent dans <a href="/site-admin/media">Images</a> et <a href="/site-admin/settings">Réglages</a>.</div><?php endif; ?>
  <div class="col-12"><label class="form-label" for="body">Texte</label><textarea data-wysiwyg aria-label="Texte" class="form-control" id="body" name="body" rows="10" maxlength="20000" required><?= e($c['body']) ?></textarea><div class="form-text">Mise en forme avec la barre d'outils. Ne mentionnez aucun nom ni photo d'enfant dans un contenu public.</div></div>
  <div class="col-12"><?php if ($canPublish): ?><button class="btn btn-ec" type="submit" name="action" value="publish"><?= $c['status'] === 'PUBLIE' ? 'Mettre à jour' : 'Publier' ?></button> <?php endif; ?><button class="btn btn-outline-secondary" type="submit" name="action" value="draft">Enregistrer en brouillon</button></div>
</form>
<?php else: ?>
<h1 class="h4"><?= e($c['title']) ?></h1>
<?php if ($c['summary']): ?><p class="text-muted"><?= e($c['summary']) ?></p><?php endif; ?>
<div class="pre-wrap card card-body mb-3"><?= e($c['body']) ?></div>
<?php endif; ?>
<p class="small text-muted no-print">Rappel : aucun nom, photo ou donnée concernant un enfant ne doit figurer dans un contenu public.</p>
<div class="d-flex gap-2 no-print">
  <?php if ($canVersion): ?><form method="post" action="/site-admin/contents/<?= e($c['uuid']) ?>/version"><?= $v->csrfField() ?><button class="btn btn-outline-secondary btn-sm" type="submit">Créer une nouvelle version</button></form><?php endif; ?>
  <?php if ($canArchive): ?><form method="post" action="/site-admin/contents/<?= e($c['uuid']) ?>/archive"><?= $v->csrfField() ?><button class="btn btn-outline-danger btn-sm" type="submit">Retirer du site</button></form><?php endif; ?>
</div>
<?php if ($canEdit) { require __DIR__ . '/_editor_data.php'; } ?>
