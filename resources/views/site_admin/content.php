<?php /** @var App\Core\View $v */
$st = ['BROUILLON' => 'Brouillon', 'PUBLIE' => 'Publié', 'ARCHIVE' => 'Archivé'];
?>
<p><a href="/site-admin" class="small">← Contenus</a></p>
<div class="small text-muted mb-2"><?= e($c['kind'] === 'PAGE' ? 'Page : ' . ($pages[$c['slug']] ?? $c['slug']) : 'Actualité') ?> · <?= e($st[$c['status']] ?? $c['status']) ?> · auteur : <?= e($c['author']) ?><?= $c['publisher'] ? ' · publié par : ' . e($c['publisher']) . ' le ' . e((string) $c['published_at']) : '' ?></div>
<?php if ($canEdit): ?>
<form method="post" action="/site-admin/contents/<?= e($c['uuid']) ?>" class="row g-2 mb-3"><?= $v->csrfField() ?>
  <div class="col-md-6"><label class="form-label" for="title">Titre</label><input class="form-control" id="title" name="title" maxlength="150" value="<?= e($c['title']) ?>" required></div>
  <div class="col-md-6"><label class="form-label" for="summary">Résumé</label><input class="form-control" id="summary" name="summary" maxlength="300" value="<?= e((string) $c['summary']) ?>"></div>
  <?php if ($c['kind'] === 'NEWS'): ?><div class="col-md-6"><label class="form-label" for="cover">Image de couverture</label><?php [$psId, $psName, $psSelected, $psDefault, $psDisabled] = ['cover', 'cover', (string) $c['cover_photo'], 'Aucune image', false]; require __DIR__ . '/_photo_select.php'; ?></div><?php endif; ?>
  <div class="col-12"><label class="form-label" for="body">Texte</label><textarea class="form-control" id="body" name="body" rows="10" maxlength="20000" required><?= e($c['body']) ?></textarea><div class="form-text">Repères : <code>## Titre</code>, <code>- élément</code>, <code>1. élément</code>, ligne vide = nouveau paragraphe, <code>[texte](/site/pages/adresse)</code> pour un lien vers une page du site, <code>![description](/site/media/…)</code> seul sur sa ligne pour une image (voir « Images »).</div></div>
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
