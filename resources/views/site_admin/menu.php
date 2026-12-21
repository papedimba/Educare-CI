<?php /** @var App\Core\View $v */
$rows = [];
foreach ($tree as $root) { $rows[] = [$root, false]; foreach ($root['children'] as $k) { $rows[] = [$k, true]; } }
$kinds = ['PAGE' => 'Page', 'SYSTEM' => 'Page fixe', 'GROUP' => 'Rubrique'];
$dest = static function (array $m) use ($pages, $system): string {
    return $m['kind'] === 'PAGE' ? '/site/pages/' . $m['target'] . (isset($pages[$m['target']]) ? '' : ' (retirée)') : ($m['kind'] === 'SYSTEM' ? ($system[$m['target']][1] ?? '?') : 'rubrique');
};
?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print"><a class="btn btn-outline-secondary btn-sm" href="/site-admin">← Contenus</a><a class="btn btn-outline-secondary btn-sm" href="/site-admin/pages">Pages</a></div>
<p class="text-muted small">Ce menu s'affiche en haut du site. Une page n'y apparaît que si son texte est publié ; une rubrique vide ou sans page publiée est cachée. Masquer une entrée ne supprime pas la page.</p>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Entrée</th><th>Type</th><th>Destination</th><th>Rubrique</th><th>Visible</th><th class="text-end">Actions</th></tr></thead><tbody>
  <?php foreach ($rows as [$m, $child]): $f = 'f' . $m['uuid']; ?>
    <tr<?= (int) $m['is_visible'] === 0 ? ' class="table-secondary"' : '' ?>>
      <td><form id="<?= e($f) ?>" method="post" action="/site-admin/menu/<?= e($m['uuid']) ?>"><?= $v->csrfField() ?></form>
        <div class="d-flex align-items-center gap-1"><?= $child ? '<span class="text-muted">↳</span>' : '' ?><input class="form-control form-control-sm" form="<?= e($f) ?>" name="label" maxlength="60" value="<?= e($m['label']) ?>" required aria-label="Libellé"></div></td>
      <td><?= e($kinds[$m['kind']] ?? $m['kind']) ?></td>
      <td><code><?= e($dest($m)) ?></code></td>
      <td><?php if ($m['kind'] === 'GROUP'): ?>—<?php else: ?><select class="form-select form-select-sm" form="<?= e($f) ?>" name="parent" aria-label="Rubrique"><option value="">(aucune)</option><?php foreach ($groups as $g): ?><option value="<?= e($g['uuid']) ?>"<?= ($m['parent_uuid'] ?? null) === $g['uuid'] ? ' selected' : '' ?>><?= e($g['label']) ?></option><?php endforeach; ?></select><?php endif; ?></td>
      <td><input class="form-check-input" type="checkbox" form="<?= e($f) ?>" name="visible" value="1"<?= (int) $m['is_visible'] === 1 ? ' checked' : '' ?> aria-label="Visible"></td>
      <td class="text-end text-nowrap">
        <button class="btn btn-ec btn-sm" form="<?= e($f) ?>" type="submit">Enregistrer</button>
        <form method="post" action="/site-admin/menu/<?= e($m['uuid']) ?>/move" class="d-inline"><?= $v->csrfField() ?><input type="hidden" name="direction" value="up"><button class="btn btn-outline-secondary btn-sm" type="submit" aria-label="Monter" title="Monter">↑</button></form>
        <form method="post" action="/site-admin/menu/<?= e($m['uuid']) ?>/move" class="d-inline"><?= $v->csrfField() ?><input type="hidden" name="direction" value="down"><button class="btn btn-outline-secondary btn-sm" type="submit" aria-label="Descendre" title="Descendre">↓</button></form>
        <form method="post" action="/site-admin/menu/<?= e($m['uuid']) ?>/delete" class="d-inline"><?= $v->csrfField() ?><button class="btn btn-outline-danger btn-sm" type="submit" title="<?= $m['kind'] === 'GROUP' ? 'Supprime la rubrique et ses entrées (les pages restent)' : 'Retire du menu (la page reste)' ?>">Retirer</button></form>
      </td>
    </tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-muted">Menu vide.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="card no-print"><div class="card-header">Ajouter une entrée</div><div class="card-body">
<form method="post" action="/site-admin/menu" class="row g-3"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="kind">Type</label><select class="form-select" id="kind" name="kind"><option value="PAGE">Page</option><option value="SYSTEM">Page fixe (actualités, formulaires…)</option><option value="GROUP">Rubrique (menu déroulant)</option></select></div>
  <div class="col-md-3"><label class="form-label" for="page">Page</label><select class="form-select" id="page" name="page"><?php foreach ($pages as $slug => $l): if ($slug === 'accueil') { continue; } ?><option value="<?= e($slug) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="system">Page fixe</label><select class="form-select" id="system" name="system"><?php foreach ($system as $k => $s): ?><option value="<?= e($k) ?>"><?= e($s[0]) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label" for="parent">Dans la rubrique</label><select class="form-select" id="parent" name="parent"><option value="">(aucune)</option><?php foreach ($groups as $g): ?><option value="<?= e($g['uuid']) ?>"><?= e($g['label']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><label class="form-label" for="label">Libellé affiché</label><input class="form-control" id="label" name="label" maxlength="60" required></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Ajouter</button> <span class="small text-muted">Selon le type, seule la liste correspondante est utilisée (« Page » ou « Page fixe »).</span></div>
</form></div></div>
