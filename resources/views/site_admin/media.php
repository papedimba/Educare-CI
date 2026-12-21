<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin">← Contenus</a>
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin/pages">Pages</a>
</div>
<p class="text-muted small">Les images téléversées servent de photo de bandeau d'une page ou d'illustration dans un texte. Chaque image est recompressée (JPEG, 1600 px au plus) et ses métadonnées sont supprimées. Pour l'insérer dans un texte, copiez la ligne indiquée et collez-la seule sur sa ligne.</p>
<?php if ($canEdit): ?>
<div class="card mb-4 no-print"><div class="card-header">Ajouter une image</div><div class="card-body">
<form method="post" action="/site-admin/media" enctype="multipart/form-data" class="row g-3"><?= $v->csrfField() ?>
  <div class="col-md-6"><label class="form-label" for="file">Fichier (JPEG, PNG ou WebP, 5 Mo au plus)</label><input class="form-control" id="file" name="file" type="file" accept="image/jpeg,image/png,image/webp" required></div>
  <div class="col-md-6"><label class="form-label" for="title">Nom de l'image (usage interne)</label><input class="form-control" id="title" name="title" maxlength="120" required></div>
  <div class="col-12"><label class="form-label" for="alt">Description pour les personnes malvoyantes</label><input class="form-control" id="alt" name="alt" maxlength="150" required></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="rights" name="rights" value="1" required><label class="form-check-label" for="rights">Je confirme avoir le droit de publier cette image et qu'aucun enfant n'y est identifiable sans l'autorisation écrite de ses responsables légaux.</label></div></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Ajouter l'image</button></div>
</form></div></div>
<?php endif; ?>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th></th><th>Image</th><th>Ligne à coller dans un texte</th><th>Ajoutée par</th><th>Utilisée</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $m): ?>
    <tr>
      <td><img class="media-thumb" src="/site-admin/media/<?= e($m['uuid']) ?>/file" alt="<?= e($m['alt_text']) ?>" width="96" height="64" loading="lazy"></td>
      <td><?= e($m['title']) ?><div class="small text-muted"><?= e((string) $m['width']) ?> × <?= e((string) $m['height']) ?> px · <?= e((string) round((int) $m['size_bytes'] / 1024)) ?> Ko</div></td>
      <td><code class="user-select-all">![<?= e($m['alt_text']) ?>](/site/media/<?= e($m['uuid']) ?>)</code></td>
      <td><?= e($m['author']) ?></td>
      <td><?= (int) $m['used'] > 0 ? e((string) $m['used']) . ' endroit(s)' : '—' ?></td>
      <td class="text-end"><?php if ($canManage && (int) $m['used'] === 0): ?><form method="post" action="/site-admin/media/<?= e($m['uuid']) ?>/retire" class="d-inline" data-confirm="Retirer cette image ?"><?= $v->csrfField() ?><button class="btn btn-outline-danger btn-sm" type="submit">Retirer</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-muted">Aucune image téléversée.</td></tr><?php endif; ?>
</tbody></table></div>
