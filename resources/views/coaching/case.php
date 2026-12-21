<?php /** @var App\Core\View $v */ ?>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($k['matricule'] . ' · ' . $k['last_name'] . ' ' . $k['first_name']) ?></strong> · <?= e($k['antenne_name']) ?> · coach : <?= e($k['coach_name']) ?></div>
  <div class="small text-muted">Ouvert le <?= e(fr_day($k['opened_on'])) ?><?= $k['closed_on'] ? ' · clos le ' . e($k['closed_on']) : '' ?></div>
  <div class="pre-wrap mt-1"><?= e($k['goal']) ?></div>
  <?php if ($canManage): ?>
  <form method="post" action="/coaching/cases/<?= e($k['uuid']) ?>/coach" class="d-flex gap-2 mt-2 no-print"><?= $v->csrfField() ?>
    <select class="form-select w-auto" name="coach" aria-label="Coach" required><option value="">Changer de coach…</option><?php foreach ($coaches as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-outline-secondary" type="submit">Confier</button></form>
  <?php endif; ?>
  <?php if ($canClose): ?><form method="post" action="/coaching/cases/<?= e($k['uuid']) ?>/close" class="mt-2 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Clore l'accompagnement</button></form><?php endif; ?>
</div></div>

<h2 class="h5">Notes de suivi</h2>
<p class="small text-muted">Visibles du coach et de la gestion ; les parents ne voient une note qu'après un partage motivé. Les rendez-vous se planifient dans le module Rendez-vous.</p>
<div class="list-group mb-3">
  <?php foreach ($notes as $n): ?>
    <div class="list-group-item">
      <div class="d-flex flex-wrap gap-2 align-items-center"><strong><?= e(fr_day($n['note_date'])) ?></strong><span class="badge text-bg-secondary"><?= e($kinds[$n['kind']] ?? $n['kind']) ?></span><span class="small text-muted"><?= e($n['author']) ?></span><?php if ((int) $n['parent_visible'] === 1): ?><span class="badge text-bg-info">Partagé aux parents</span><?php endif; ?></div>
      <div class="pre-wrap mt-1"><?= e($n['content']) ?></div>
      <?php if ($canShare): ?><form method="post" action="/coaching/notes/<?= e($n['uuid']) ?>/share" class="d-flex gap-1 mt-2 no-print"><?= $v->csrfField() ?><input type="hidden" name="case" value="<?= e($k['uuid']) ?>"><input type="hidden" name="share" value="<?= (int) $n['parent_visible'] === 1 ? '0' : '1' ?>">
        <input class="form-control form-control-sm w-auto" name="reason" placeholder="Motif (obligatoire)" aria-label="Motif du partage ou du retrait" minlength="5" maxlength="255" required><button class="btn btn-sm btn-outline-primary" type="submit"><?= (int) $n['parent_visible'] === 1 ? 'Retirer aux parents' : 'Partager aux parents' ?></button></form><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($notes === []): ?><div class="list-group-item text-muted">Aucune note.</div><?php endif; ?>
</div>
<?php if ($canNote): ?>
<form method="post" action="/coaching/cases/<?= e($k['uuid']) ?>/notes" class="row g-2 no-print"><?= $v->csrfField() ?>
  <div class="col-md-3"><input class="form-control" type="date" name="note_date" aria-label="Date" max="<?= e(gmdate('Y-m-d')) ?>" required></div>
  <div class="col-md-3"><select class="form-select" name="kind" aria-label="Type"><?php foreach ($kinds as $key => $l): ?><option value="<?= e($key) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-12"><textarea class="form-control" name="content" rows="4" maxlength="3000" placeholder="Faits observés, échanges, engagements (aucun diagnostic)" aria-label="Note" required></textarea></div>
  <div class="col-12"><button class="btn btn-ec" type="submit">Ajouter la note</button></div></form>
<?php endif; ?>
