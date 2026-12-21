<?php $base = '/care/children/' . $ch['uuid']; $hasDraft = false; foreach ($versions as $p) { $hasDraft = $hasDraft || $p['status'] === 'BROUILLON'; } ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Projet personnalisé d'accompagnement — <?= e($ch['matricule']) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<a class="btn btn-link ps-0 no-print" href="<?= e($base) ?>">← Dossier de <?= e($ch['first_name']) ?></a>
<?php if ($team && $canCreate && !$hasDraft): ?>
<form method="post" action="<?= e($base) ?>/ppa" class="row g-2 mb-4 no-print"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label small" for="start_date">Début</label><input class="form-control" type="date" id="start_date" name="start_date" required></div>
  <div class="col-md-3"><label class="form-label small" for="review_date">Revue</label><input class="form-control" type="date" id="review_date" name="review_date" required></div>
  <div class="col-md-6"><label class="form-label small" for="summary">Synthèse (facultative)</label><textarea class="form-control" id="summary" name="summary" rows="2" maxlength="10000"></textarea></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Créer une nouvelle version (brouillon)</button></div>
</form>
<?php endif; ?>
<?php foreach ($versions as $p): ?>
<div class="card mb-3"><div class="card-body">
  <div class="d-flex flex-wrap gap-2 align-items-center"><h2 class="h6 mb-0">Version <?= e($p['version']) ?></h2>
    <span class="badge text-bg-<?= ['ACTIF' => 'success', 'BROUILLON' => 'secondary', 'ARCHIVE' => 'dark'][$p['status']] ?>"><?= e($p['status']) ?></span>
    <span class="small text-muted"><?= e(fr_day($p['start_date'])) ?> → revue <?= e(fr_day($p['review_date'])) ?> · rédigé par <?= e($p['creator']) ?><?= $p['validator'] ? ' · validé par ' . e($p['validator']) : '' ?></span></div>
  <?php if ($p['summary'] !== ''): ?><p class="pre-wrap mt-2"><?= e($p['summary']) ?></p><?php endif; ?>
  <ul class="list-group my-2">
    <?php foreach ($p['objectives'] as $o): ?>
    <li class="list-group-item"><strong><?= e($domains[$o['domain']] ?? $o['domain']) ?></strong> — <?= e($objStatus[$o['status']] ?? $o['status']) ?><?= $o['target_date'] ? ' · cible ' . e($o['target_date']) : '' ?>
      <div class="pre-wrap"><?= e($o['description']) ?></div>
      <?php if ($o['parent_visible_text']): ?><div class="small text-muted">Texte destiné aux parents : <?= e($o['parent_visible_text']) ?></div><?php endif; ?>
      <?php if ($team && $canCreate && $p['status'] !== 'ARCHIVE'): ?>
      <form method="post" action="<?= e($base) ?>/ppa/<?= e($p['uuid']) ?>/objectives/<?= e($o['uuid']) ?>/status" class="d-flex gap-2 mt-1 no-print"><?= $v->csrfField() ?>
        <select class="form-select form-select-sm w-auto" name="status" aria-label="Statut"><?php foreach ($objStatus as $k => $l): ?><option value="<?= e($k) ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
        <button class="btn btn-sm btn-outline-secondary" type="submit">Mettre à jour</button></form><?php endif; ?></li>
    <?php endforeach; ?>
    <?php if ($p['objectives'] === []): ?><li class="list-group-item text-muted">Aucun objectif.</li><?php endif; ?>
  </ul>
  <?php if ($team && $canCreate && $p['status'] === 'BROUILLON'): ?>
  <form method="post" action="<?= e($base) ?>/ppa/<?= e($p['uuid']) ?>/objectives" class="row g-2 no-print"><?= $v->csrfField() ?>
    <div class="col-md-4"><select class="form-select" name="domain" aria-label="Domaine"><?php foreach ($domains as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><input class="form-control" type="date" name="target_date" aria-label="Date cible"></div>
    <div class="col-12"><textarea class="form-control" name="description" rows="2" required maxlength="5000" placeholder="Objectif (chiffré)" aria-label="Objectif"></textarea></div>
    <div class="col-12"><input class="form-control" name="parent_visible_text" maxlength="500" placeholder="Formulation destinée aux parents (facultatif, rédigée à part)" aria-label="Texte parents"></div>
    <div class="col-12"><button class="btn btn-outline-secondary" type="submit">Ajouter l'objectif</button></div>
  </form>
  <?php if ($canValidate): ?><form method="post" action="<?= e($base) ?>/ppa/<?= e($p['uuid']) ?>/activate" class="mt-2 no-print" data-confirm="Activer cette version ? La version active actuelle sera archivée."><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Valider et activer</button></form><?php endif; ?>
  <?php endif; ?>
</div></div>
<?php endforeach; ?>
<?php if ($versions === []): ?><p class="text-muted">Aucun PPA.</p><?php endif; ?>
<p class="print-only small"><strong>Document confidentiel</strong> — données sensibles, à ne pas diffuser. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
