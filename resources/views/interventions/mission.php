<?php /** @var App\Core\View $v */ ?>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($m['title']) ?></strong> · <?= e($m['partner_name']) ?><?= $m['city'] ? ' (' . e($m['city']) . ')' : '' ?> · <?= e($m['antenne_name']) ?></div>
  <div><?= e(fr_day($m['mission_date']) . ' ' . substr((string) $m['start_time'], 0, 5) . '–' . substr((string) $m['end_time'], 0, 5)) ?> · <?= e($statuses[$m['status']] ?? $m['status']) ?></div>
  <?php if ($m['objective']): ?><div class="small pre-wrap"><?= e($m['objective']) ?></div><?php endif; ?>
  <?php if ($m['contact_name'] || $m['contact_phone'] || $m['contact_email']): ?><div class="small text-muted">Contact : <?= e(trim(($m['contact_name'] ?? '') . ' ' . ($m['contact_phone'] ?? '') . ' ' . ($m['contact_email'] ?? ''))) ?></div><?php endif; ?>
  <div class="small text-muted">Intervenants : <?= e($staff === [] ? 'aucun' : implode(', ', array_column($staff, 'display_name'))) ?></div>
  <?php if ($canManage): ?>
  <form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/staff" class="d-flex gap-2 mt-2 no-print"><?= $v->csrfField() ?>
    <select class="form-select w-auto" name="user" aria-label="Intervenant" required><option value="">Affecter un intervenant…</option><?php foreach ($staffCandidates as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-outline-secondary" type="submit">Affecter</button></form>
  <form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/cancel" class="mt-2 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler la mission</button></form>
  <?php endif; ?>
  <?php if ($canDone): ?><form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/done" class="mt-2 no-print"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Marquer la mission comme réalisée</button></form><?php endif; ?>
</div></div>

<h2 class="h5">Enfants concernés</h2>
<ul><?php foreach ($children as $c): ?><li><?= e($c['matricule'] . ' · ' . $c['last_name'] . ' ' . $c['first_name']) ?></li><?php endforeach; ?><?= $children === [] ? '<li class="text-muted">Aucun enfant précisé.</li>' : '' ?></ul>
<?php if ($canManage): ?>
<form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/children" class="d-flex gap-2 mb-4 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto" name="child" aria-label="Enfant" required><option value="">Ajouter un enfant inscrit…</option><?php foreach ($childCandidates as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' · ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-ec" type="submit">Ajouter</button></form>
<?php endif; ?>

<h2 class="h5">Rapport de mission</h2>
<?php if ($report !== null): ?>
  <p class="small text-muted">Statut : <?= e($repStatuses[$report['status']] ?? $report['status']) ?> · auteur : <?= e($report['author_name']) ?><?= $report['reviewer_name'] ? ' · validé par ' . e($report['reviewer_name']) : '' ?></p>
  <?php if ($report['return_reason'] && $report['status'] === 'BROUILLON'): ?><div class="alert alert-warning">Renvoyé par le relecteur : <?= e($report['return_reason']) ?></div><?php endif; ?>
<?php endif; ?>
<?php if ($canWrite): ?>
<form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/report" class="mb-3"><?= $v->csrfField() ?>
  <?php foreach ($fields as $k => $label): ?>
    <div class="mb-2"><label class="form-label" for="f-<?= e($k) ?>"><?= e($label) ?></label><textarea class="form-control" id="f-<?= e($k) ?>" name="<?= e($k) ?>" rows="4" maxlength="3000"><?= e((string) ($report['content'][$k] ?? '')) ?></textarea></div>
  <?php endforeach; ?>
  <button class="btn btn-outline-secondary" type="submit">Enregistrer le brouillon</button>
</form>
<?php if ($report !== null): ?><form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/report/submit"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Soumettre à relecture</button></form><?php endif; ?>
<?php elseif ($report !== null): ?>
  <?php foreach ($fields as $k => $label): ?>
    <h3 class="h6"><?= e($label) ?></h3><div class="pre-wrap mb-2"><?= e((string) ($report['content'][$k] ?? '')) ?></div>
  <?php endforeach; ?>
<?php else: ?>
  <p class="text-muted">Aucun rapport pour le moment.</p>
<?php endif; ?>
<?php if ($report !== null && (int) ($report['parent_visible'] ?? 0) === 1): ?><p><span class="badge text-bg-info">Partagé aux parents des enfants concernés</span></p><?php endif; ?>
<?php if ($canShare): ?>
<form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/report/share" class="d-flex gap-1 mt-3 no-print"><?= $v->csrfField() ?><input type="hidden" name="share" value="<?= (int) $report['parent_visible'] === 1 ? '0' : '1' ?>">
  <input class="form-control w-auto" name="reason" placeholder="Motif (obligatoire)" aria-label="Motif du partage ou du retrait" minlength="5" maxlength="255" required>
  <button class="btn btn-outline-primary" type="submit"><?= (int) $report['parent_visible'] === 1 ? 'Retirer aux parents' : 'Partager aux parents (déroulement et suites à donner)' ?></button></form>
<?php endif; ?>
<?php if ($canReview): ?>
<div class="d-flex flex-wrap gap-2 mt-3 no-print">
  <form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/report/validate"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Valider le rapport</button></form>
  <form method="post" action="/interventions/missions/<?= e($m['uuid']) ?>/report/return" class="d-flex gap-1"><?= $v->csrfField() ?>
    <input class="form-control w-auto" name="reason" placeholder="Motif du renvoi" aria-label="Motif du renvoi" minlength="5" maxlength="255" required><button class="btn btn-outline-danger" type="submit">Renvoyer à l'auteur</button></form>
</div>
<?php endif; ?>
