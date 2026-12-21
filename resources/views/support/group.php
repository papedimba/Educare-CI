<?php /** @var App\Core\View $v */ ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Atelier de soutien — <?= e($g['name']) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($g['name']) ?></strong> · <?= e($g['subject']) ?> · <?= e($g['antenne_name'] . ' · ' . $g['year_label']) ?> · <?= e($g['status'] === 'ACTIF' ? 'Actif' : 'Clos') ?></div>
  <div class="small text-muted">Intervenants : <?= e($staff === [] ? 'aucun' : implode(', ', array_column($staff, 'display_name'))) ?></div>
  <?php if ($canManage): ?>
  <form method="post" action="/support/groups/<?= e($g['uuid']) ?>/staff" class="d-flex gap-2 mt-2 no-print"><?= $v->csrfField() ?>
    <select class="form-select w-auto" name="user" aria-label="Intervenant" required><option value="">Ajouter un intervenant…</option><?php foreach ($staffCandidates as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-outline-secondary" type="submit">Ajouter</button></form>
  <form method="post" action="/support/groups/<?= e($g['uuid']) ?>/close" class="mt-2 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Clore l'atelier (sortie de tous les enfants)</button></form>
  <?php endif; ?>
</div></div>

<h2 class="h5">Enfants</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Enfant</th><th>Depuis</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($members as $m): ?><tr><td><?= e($m['matricule'] . ' · ' . $m['last_name'] . ' ' . $m['first_name']) ?></td><td><?= e(fr_day($m['start_date'])) ?></td>
    <td class="text-end no-print"><?php if ($canManage): ?><form method="post" action="/support/members/<?= e($m['uuid']) ?>/end"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Sortie</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if ($members === []): ?><tr><td colspan="3" class="text-center text-muted">Aucun enfant.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canManage): ?>
<form method="post" action="/support/groups/<?= e($g['uuid']) ?>/members" class="d-flex gap-2 mb-4 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto" name="child" aria-label="Enfant" required><option value="">Ajouter un enfant inscrit…</option><?php foreach ($childCandidates as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' · ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-ec" type="submit">Ajouter</button></form>
<?php endif; ?>

<h2 class="h5">Séances</h2>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Date</th><th>Horaire</th><th>Thème</th><th>Appel</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($sessions as $s): ?><tr<?= $s['status'] === 'ANNULEE' ? ' class="text-muted text-decoration-line-through"' : '' ?>><td><?= e(fr_day($s['session_date'])) ?></td><td><?= e(substr((string) $s['start_time'], 0, 5) . '–' . substr((string) $s['end_time'], 0, 5)) ?></td><td><?= e((string) ($s['topic'] ?? '—')) ?></td><td><?= e($s['recorded'] > 0 ? 'fait' : '—') ?></td><td class="text-end no-print"><a class="btn btn-sm btn-outline-secondary" href="/support/sessions/<?= e($s['uuid']) ?>">Ouvrir</a></td></tr><?php endforeach; ?>
  <?php if ($sessions === []): ?><tr><td colspan="5" class="text-center text-muted">Aucune séance.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canTeach): ?>
<form method="post" action="/support/groups/<?= e($g['uuid']) ?>/sessions" class="row g-2 mb-4 no-print"><?= $v->csrfField() ?>
  <div class="col-md-3"><input class="form-control" type="date" name="session_date" aria-label="Date" required></div>
  <div class="col-md-2"><input class="form-control" type="time" name="start_time" aria-label="Début" required></div>
  <div class="col-md-2"><input class="form-control" type="time" name="end_time" aria-label="Fin" required></div>
  <div class="col-md-4"><input class="form-control" name="topic" placeholder="Thème (sans nom d'enfant)" aria-label="Thème" maxlength="150"></div>
  <div class="col-md-1"><button class="btn btn-outline-secondary w-100" type="submit">+</button></div></form>
<?php endif; ?>

<h2 class="h5">Objectifs individuels</h2>
<p class="small text-muted">Visibles de l'équipe seulement ; les parents ne voient un objectif qu'après un partage motivé.</p>
<div class="list-group mb-3">
  <?php foreach ($objectives as $o): ?>
    <div class="list-group-item">
      <div class="d-flex flex-wrap gap-2 align-items-center"><strong><?= e($o['last_name'] . ' ' . $o['first_name']) ?></strong><span class="badge text-bg-secondary"><?= e($objLabels[$o['status']] ?? $o['status']) ?></span><?php if ((int) $o['parent_visible'] === 1): ?><span class="badge text-bg-info">Partagé aux parents</span><?php endif; ?></div>
      <div class="pre-wrap mt-1"><?= e($o['text']) ?></div>
      <div class="d-flex flex-wrap gap-2 mt-2 no-print">
        <?php if ($canTeach): ?><form method="post" action="/support/objectives/<?= e($o['uuid']) ?>/status" class="d-flex gap-1"><?= $v->csrfField() ?><input type="hidden" name="group" value="<?= e($g['uuid']) ?>">
          <select class="form-select form-select-sm w-auto" name="status" aria-label="Statut de l'objectif"><?php foreach ($objLabels as $k => $l): ?><option value="<?= e($k) ?>"<?= $o['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-secondary" type="submit">Mettre à jour</button></form><?php endif; ?>
        <?php if ($canShare): ?><form method="post" action="/support/objectives/<?= e($o['uuid']) ?>/share" class="d-flex gap-1"><?= $v->csrfField() ?><input type="hidden" name="group" value="<?= e($g['uuid']) ?>"><input type="hidden" name="share" value="<?= (int) $o['parent_visible'] === 1 ? '0' : '1' ?>">
          <input class="form-control form-control-sm w-auto" name="reason" placeholder="Motif (obligatoire)" aria-label="Motif du partage ou du retrait" minlength="5" maxlength="255" required><button class="btn btn-sm btn-outline-primary" type="submit"><?= (int) $o['parent_visible'] === 1 ? 'Retirer aux parents' : 'Partager aux parents' ?></button></form><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
  <?php if ($objectives === []): ?><div class="list-group-item text-muted">Aucun objectif.</div><?php endif; ?>
</div>
<?php if ($canTeach && $members !== []): ?>
<form method="post" action="/support/groups/<?= e($g['uuid']) ?>/objectives" class="row g-2 no-print"><?= $v->csrfField() ?>
  <div class="col-md-4"><select class="form-select" name="child" aria-label="Enfant" required><option value="">Enfant…</option><?php foreach ($members as $m): ?><option value="<?= e($m['child_uuid']) ?>"><?= e($m['last_name'] . ' ' . $m['first_name']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-6"><input class="form-control" name="text" placeholder="Objectif (fait pédagogique, aucun diagnostic)" aria-label="Objectif" minlength="3" maxlength="300" required></div>
  <div class="col-md-2"><button class="btn btn-outline-secondary w-100" type="submit">Ajouter</button></div></form>
<?php endif; ?>
<p class="print-only small"><strong>Document confidentiel</strong> — usage interne, à ne pas remettre aux familles. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
