<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin">← Contenus</a>
  <a class="btn btn-outline-secondary btn-sm" href="/site-admin/media">Images</a>
  <?php if ($canManage): ?><a class="btn btn-outline-secondary btn-sm" href="/site-admin/menu">Menu du site</a><?php endif; ?>
</div>
<p class="text-muted small">Une page a une adresse, un titre, une photo de bandeau et un texte. Créez la page avec son texte et publiez-la tout de suite. Le menu se règle dans « Menu du site ».</p>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Page</th><th>Adresse</th><th>État</th><th>Menu</th><th>Photo</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $p): ?>
    <tr>
      <td><?= e($p['label']) ?><?= (int) $p['is_system'] === 1 ? ' <span class="badge text-bg-secondary">socle</span>' : '' ?></td>
      <td><code><?= $p['slug'] === 'accueil' ? '/site' : '/site/pages/' . e($p['slug']) ?></code></td>
      <td><?= (int) $p['is_live'] === 1 ? '<span class="badge text-bg-success">Publiée</span>' : '<span class="badge text-bg-light border">Non publiée</span>' ?><?= (int) $p['has_draft'] === 1 ? ' <span class="badge text-bg-warning">Brouillon</span>' : '' ?></td>
      <td><?= (int) $p['in_menu'] > 0 ? 'Oui' : '—' ?></td>
      <td><?= e($photos[$p['banner_photo']][0] ?? ($p['media_title'] ?? '—')) ?></td>
      <td class="text-end"><a class="btn btn-outline-secondary btn-sm" href="/site-admin/pages/<?= e($p['uuid']) ?>">Ouvrir</a></td>
    </tr>
  <?php endforeach; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<div class="card no-print mb-3"><div class="card-header">Pages types du cahier des charges</div><div class="card-body">
<p class="small mb-2">Installe et publie d'un clic les pages du site (présentation, valeurs, équipe, éthique, programmes et chaque service, admission, contact), une première actualité et un menu organisé en rubriques. Les pages déjà rédigées ne sont jamais écrasées. Chaque texte reste modifiable ensuite avec l'éditeur.</p>
<form method="post" action="/site-admin/starter" class="d-flex flex-wrap gap-3 align-items-center"><?= $v->csrfField() ?>
  <div class="form-check"><input class="form-check-input" type="checkbox" id="replace_menu" name="replace_menu" value="1" checked><label class="form-check-label" for="replace_menu">Remplacer le menu actuel par le menu type</label></div>
  <button class="btn btn-ec" type="submit">Installer et publier</button>
</form></div></div>
<?php endif; ?>
<?php if ($canEdit): ?>
<div class="card no-print"><div class="card-header">Nouvelle page</div><div class="card-body">
<form method="post" action="/site-admin/pages" class="row g-3"><?= $v->csrfField() ?>
  <div class="col-md-6"><label class="form-label" for="label">Titre de la page</label><input class="form-control" id="label" name="label" maxlength="100" required></div>
  <div class="col-md-6"><label class="form-label" for="slug">Adresse (facultatif)</label><div class="input-group"><span class="input-group-text">/site/pages/</span><input class="form-control" id="slug" name="slug" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="créée à partir du titre"></div><div class="form-text">Minuscules, chiffres et tirets. Elle ne se change plus ensuite.</div></div>
  <div class="col-md-5"><label class="form-label" for="photo">Photo du bandeau</label><select class="form-select" id="photo" name="photo"><option value="">Photo par défaut (façade)</option><optgroup label="Bibliothèque"><?php foreach ($photos as $k => $ph): ?><option value="<?= e($k) ?>"><?= e($ph[0]) ?></option><?php endforeach; ?></optgroup><?php if ($media !== []): ?><optgroup label="Images téléversées"><?php foreach ($media as $m): ?><option value="media:<?= e($m['uuid']) ?>"><?= e($m['title']) ?></option><?php endforeach; ?></optgroup><?php endif; ?></select></div>
  <div class="col-md-7"><label class="form-label" for="intro">Phrase d'introduction (facultatif)</label><input class="form-control" id="intro" name="intro" maxlength="200"></div>
  <?php if ($canManage): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="menu" name="menu" value="1" checked><label class="form-check-label" for="menu">L'ajouter au menu (elle n'y apparaîtra qu'une fois son texte publié)</label></div></div><?php endif; ?>
  <div class="col-12"><label class="form-label" for="body">Texte de la page</label><textarea data-wysiwyg aria-label="Texte" class="form-control" id="body" name="body" rows="8" maxlength="20000"></textarea><div class="form-text">Mise en forme avec la barre d'outils. Ne mentionnez aucun nom ni photo d'enfant dans un contenu public.</div></div>
  <div class="col-12 d-flex gap-2"><button class="btn btn-ec" type="submit" name="action" value="publish">Créer et publier</button><button class="btn btn-outline-secondary" type="submit" name="action" value="draft">Enregistrer en brouillon</button></div>
</form></div></div>
<?php endif; ?>
<?php $pages = array_column($rows, 'label', 'slug'); require __DIR__ . '/_editor_data.php'; ?>
