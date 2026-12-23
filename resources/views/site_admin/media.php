<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin">← Contenus</a>
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin/pages">Pages</a>
</div>
<h2 class="h5">Photos en place sur le site</h2>
<p class="text-muted small">Remplacer une photo la change partout où elle est utilisée. Vous pouvez revenir à l'originale à tout moment.</p>
<div class="row g-3 mb-4">
<?php foreach ($slots as $key => [$label, $alt]): $done = $replaced[$key] ?? null; ?>
  <div class="col-sm-6 col-lg-4"><div class="card h-100">
    <a href="/site-admin/photo/<?= e($key) ?>" target="_blank" rel="noopener"><img class="card-img-top media-card" src="/site-admin/photo/<?= e($key) ?>" alt="<?= e($done['alt'] ?? $alt) ?>" loading="lazy"></a>
    <div class="card-body p-2">
      <div class="fw-semibold small"><?= e($label) ?><?= $done !== null ? ' <span class="badge text-bg-success">Remplacée</span>' : '' ?></div>
      <div class="small text-muted"><?= e($done['alt'] ?? $alt) ?></div>
      <?php if ($canPublish): ?>
      <details class="mt-2"><summary class="small fw-semibold">Remplacer</summary>
        <form method="post" action="/site-admin/photo/<?= e($key) ?>" enctype="multipart/form-data" class="mt-2"><?= $v->csrfField() ?>
          <input class="form-control form-control-sm mb-2" type="file" name="file" accept="image/jpeg,image/png,image/webp" aria-label="Nouvelle photo" required>
          <input class="form-control form-control-sm mb-2" name="alt" maxlength="150" placeholder="Description de la nouvelle photo" aria-label="Description de la nouvelle photo" required>
          <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="rights" value="1" required> J'ai le droit de publier cette image et aucun enfant n'y est identifiable sans autorisation écrite.</label>
          <button class="btn btn-ec btn-sm" type="submit">Remplacer la photo</button>
        </form>
      </details>
      <?php if ($done !== null): ?><form method="post" action="/site-admin/photo/<?= e($key) ?>/restore" class="mt-2" data-confirm="Revenir à la photo d'origine ?"><?= $v->csrfField() ?><button class="btn btn-outline-secondary btn-sm" type="submit">Photo d'origine</button></form><?php endif; ?>
      <?php endif; ?>
    </div>
  </div></div>
<?php endforeach; ?>
</div>
<h2 class="h5">Vos images</h2>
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
      <td><a href="/site-admin/media/<?= e($m['uuid']) ?>/file" target="_blank" rel="noopener"><img class="media-thumb" src="/site-admin/media/<?= e($m['uuid']) ?>/file" alt="<?= e($m['alt_text']) ?>" width="96" height="64" loading="lazy"></a></td>
      <td><?= e($m['title']) ?><div class="small text-muted"><?= e((string) $m['width']) ?> × <?= e((string) $m['height']) ?> px · <?= e((string) round((int) $m['size_bytes'] / 1024)) ?> Ko</div></td>
      <td><code class="user-select-all">![<?= e($m['alt_text']) ?>](/site/media/<?= e($m['uuid']) ?>)</code></td>
      <td><?= e($m['author']) ?></td>
      <td><?= (int) $m['used'] > 0 ? e((string) $m['used']) . ' endroit(s)' : '—' ?></td>
      <td class="text-end"><?php if ($canPublish): ?><details class="text-start mb-1"><summary class="small fw-semibold">Modifier</summary>
        <form method="post" action="/site-admin/media/<?= e($m['uuid']) ?>" enctype="multipart/form-data" class="mt-2"><?= $v->csrfField() ?>
          <input class="form-control form-control-sm mb-2" name="title" maxlength="120" value="<?= e($m['title']) ?>" aria-label="Nom de l'image" required>
          <input class="form-control form-control-sm mb-2" name="alt" maxlength="150" value="<?= e($m['alt_text']) ?>" aria-label="Description" required>
          <label class="small">Nouveau fichier (facultatif)<input class="form-control form-control-sm mb-2" type="file" name="file" accept="image/jpeg,image/png,image/webp"></label>
          <label class="form-check small mb-2"><input class="form-check-input" type="checkbox" name="rights" value="1"> Pour un nouveau fichier : j'ai le droit de le publier, aucun enfant identifiable sans autorisation écrite.</label>
          <button class="btn btn-ec btn-sm" type="submit">Enregistrer</button>
        </form></details><?php endif; ?><?php if ($canManage && (int) $m['used'] === 0): ?><form method="post" action="/site-admin/media/<?= e($m['uuid']) ?>/retire" class="d-inline" data-confirm="Retirer cette image ?"><?= $v->csrfField() ?><button class="btn btn-outline-danger btn-sm" type="submit">Retirer</button></form><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-muted">Aucune image téléversée.</td></tr><?php endif; ?>
</tbody></table></div>
