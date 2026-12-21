<?php /** @var App\Core\View $v */
$err = static fn (string $k): string => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : ''; ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Rapport internat</div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($r['first_name'] . ' ' . $r['last_name']) ?></strong> · <?= e($r['matricule']) ?></div>
  <div class="small text-muted">Période <?= e($r['period_start'] . ' → ' . $r['period_end']) ?> · rédigé par <?= e($r['author']) ?></div>
  <div class="mt-1"><span class="badge text-bg-<?= $r['status'] === 'VALIDE' ? 'success' : ($r['status'] === 'SOUMIS' ? 'warning' : 'secondary') ?>"><?= e($statuses[$r['status']] ?? $r['status']) ?></span>
    <?= $r['published_at'] !== null ? '<span class="badge text-bg-info">Publié aux parents</span>' : '' ?></div>
</div></div>
<?php if ($canEdit): ?>
<form method="post" action="/boarding/reports/<?= e($r['uuid']) ?>/update" class="mb-3 no-print"><?= $v->csrfField() ?>
  <div class="row g-2 mb-2">
    <div class="col-md-3"><label class="form-label" for="period_start">Début</label><input class="form-control" type="date" id="period_start" name="period_start" value="<?= e((string) ($in['period_start'] ?? $r['period_start'])) ?>" required><?= $err('period_start') ?></div>
    <div class="col-md-3"><label class="form-label" for="period_end">Fin</label><input class="form-control" type="date" id="period_end" name="period_end" value="<?= e((string) ($in['period_end'] ?? $r['period_end'])) ?>" required></div>
  </div>
  <?php foreach ($fields as $k => $label): ?>
    <div class="mb-2"><label class="form-label" for="<?= e($k) ?>"><?= e($label) ?></label><textarea class="form-control" id="<?= e($k) ?>" name="<?= e($k) ?>" rows="4" maxlength="3000"><?= e((string) ($in[$k] ?? $r['content'][$k])) ?></textarea><?= $err($k) ?></div>
  <?php endforeach; ?>
  <button class="btn btn-outline-secondary" type="submit">Enregistrer</button>
</form>
<form method="post" action="/boarding/reports/<?= e($r['uuid']) ?>/submit" class="no-print"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Soumettre à relecture</button></form>
<?php else: ?>
  <?php foreach ($fields as $k => $label): if ($r['content'][$k] === '') { continue; } ?>
    <h2 class="h6"><?= e($label) ?></h2><p class="pre-wrap"><?= e($r['content'][$k]) ?></p>
  <?php endforeach; ?>
<?php endif; ?>
<?php if ($canReview && $r['status'] === 'SOUMIS'): ?>
<div class="card border-warning my-3 no-print"><div class="card-header">Relecture</div><div class="card-body">
  <form method="post" action="/boarding/reports/<?= e($r['uuid']) ?>/review" class="row g-2"><?= $v->csrfField() ?>
    <div class="col-md-8"><label class="form-label" for="reason">Motif (obligatoire pour un renvoi)</label><input class="form-control" id="reason" name="reason" maxlength="255"><?= $err('reason') ?></div>
    <div class="col-md-4 d-flex align-items-end gap-2"><button class="btn btn-success" type="submit" name="decision" value="approve">Valider</button><button class="btn btn-outline-danger" type="submit" name="decision" value="return">Renvoyer</button></div>
  </form></div></div>
<?php endif; ?>
<?php if ($canReview && $r['status'] === 'VALIDE'): ?>
<div class="card my-3 no-print"><div class="card-header">Publication aux parents</div><div class="card-body">
  <form method="post" action="/boarding/reports/<?= e($r['uuid']) ?>/publish" class="d-flex flex-wrap gap-2"><?= $v->csrfField() ?>
    <input type="hidden" name="publish" value="<?= $r['published_at'] === null ? '1' : '0' ?>">
    <input class="form-control w-auto" name="reason" placeholder="Motif (obligatoire)" aria-label="Motif de la publication ou du retrait" minlength="5" maxlength="255" required>
    <button class="btn btn-outline-primary" type="submit"><?= $r['published_at'] === null ? 'Publier aux parents' : 'Retirer aux parents' ?></button>
  </form></div></div>
<?php endif; ?>
<h2 class="h6 mt-3">Historique</h2>
<ul class="small"><?php foreach ($r['log'] as $l): ?><li><?= e(fr_dt($l['created_at']) . ' · ' . $l['action'] . ' · ' . $l['display_name'] . ($l['reason'] ? ' — ' . $l['reason'] : '')) ?></li><?php endforeach; ?><?= $r['log'] === [] ? '<li class="text-muted">Aucun événement.</li>' : '' ?></ul>
<p class="print-only small"><strong>Document confidentiel</strong> — données sensibles, à ne pas diffuser. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
