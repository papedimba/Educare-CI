<?php $base = '/care/children/' . $ch['uuid'] . '/records/' . $rec['uuid']; $c = $rec['content']; ?>
<a class="btn btn-link ps-0 no-print" href="/care/children/<?= e($ch['uuid']) ?>">← Dossier</a>
<div class="card mb-3"><div class="card-body">
  <div class="d-flex flex-wrap gap-2 mb-2"><span class="badge text-bg-primary"><?= e($kinds[$rec['kind']] ?? $rec['kind']) ?></span>
    <span class="badge text-bg-<?= ['VALIDE' => 'success', 'SOUMIS' => 'warning'][$rec['status']] ?? 'secondary' ?>"><?= ['VALIDE' => 'Validé', 'SOUMIS' => 'En relecture'][$rec['status']] ?? 'Brouillon' ?></span>
    <span class="badge text-bg-light"><?= e(App\Services\ClinicalService::VISIBILITIES[$rec['visibility']] ?? $rec['visibility']) ?></span></div>
  <h2 class="h5"><?= e($c['title'] ?? '') ?></h2>
  <p class="small text-muted"><?= e(App\Core\Time::local($rec['occurred_at'])) ?> — <?= e($rec['author']) ?><?= isset($c['instrument']) && $c['instrument'] !== '' ? ' — ' . e($c['instrument']) : '' ?></p>
  <?php foreach ($abc as $k => $label): if (!empty($c[$k])): ?><h3 class="h6"><?= e($label) ?></h3><p class="pre-wrap"><?= e($c[$k]) ?></p><?php endif; endforeach; ?>
  <?php if ($rec['kind'] === 'ABC'): ?><p class="small">Intensité <?= e($c['intensity'] ?? '') ?>/5 · durée <?= e($c['duration_seconds'] ?? 0) ?> s<?= !empty($c['context']) ? ' · ' . e($c['context']) : '' ?></p><?php endif; ?>
  <?php if (!empty($c['template'])): ?><table class="table table-sm"><thead><tr><th>Critère</th><th>Réponse</th></tr></thead><tbody>
    <?php foreach ($c['template']['items'] as $it): ?><tr><td><?= e($it['label']) ?></td><td><?= e(($c['answers'][$it['id']] ?? '—') . ($it['type'] === 'scale' && isset($c['answers'][$it['id']]) ? ' / ' . $it['max'] : '')) ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
  <?php if (!empty($c['period_start']) || !empty($c['period_end'])): ?><p class="small">Période couverte : <?= e(($c['period_start'] ?? '') ?: '…') ?> → <?= e(($c['period_end'] ?? '') ?: '…') ?></p><?php endif; ?>
  <?php if ($rec['kind'] === 'SEANCE'): foreach ($seanceFields as $k => $label): if (!empty($c[$k])): ?><h3 class="h6"><?= e($label) ?></h3><p class="pre-wrap"><?= e($c[$k]) ?></p><?php endif; endforeach; endif; ?>
  <?php if (!empty($c['text'])): ?><?= $rec['kind'] === 'SEANCE' ? '<h3 class="h6">Observations</h3>' : '' ?><p class="pre-wrap"><?= e($c['text']) ?></p><?php endif; ?>
</div></div>
<?php if ($rec['reviews']): ?><div class="card mb-2"><div class="card-body py-2"><div class="small fw-semibold">Circuit de relecture</div><ul class="small mb-0">
  <?php foreach ($rec['reviews'] as $l): ?><li><?= e(App\Core\Time::local($l['created_at'])) ?> — <?= e(['SUBMIT' => 'Soumis', 'VALIDATE' => 'Validé', 'RETURN' => 'Renvoyé'][$l['action']] ?? $l['action']) ?> par <?= e($l['who']) ?><?= $l['reason'] ? ' : ' . e($l['reason']) : '' ?></li><?php endforeach; ?></ul></div></div><?php endif; ?>
<?php if ($rec['visibility'] === 'PARENT'): ?><div class="card mb-2 border-success"><div class="card-body py-2"><div class="small fw-semibold">Échanges avec la famille</div>
  <?php foreach ($rec['reads'] as $d): ?><div class="small text-success">Lu par <?= e($d['last_name'] . ' ' . $d['first_name']) ?> le <?= e(App\Core\Time::local($d['read_at'])) ?></div><?php endforeach; ?>
  <?php if (!$rec['reads']): ?><div class="small text-muted">Lecture non encore confirmée par la famille.</div><?php endif; ?>
  <?php foreach ($rec['replies'] as $q): ?><div class="border-top mt-2 pt-2"><div class="small text-muted"><?= e(['REPONSE' => 'Réponse', 'DOMICILE' => 'Évolution à domicile', 'SIGNALEMENT' => 'Signalement'][$q['kind']] ?? $q['kind']) ?> · <?= e($q['last_name'] . ' ' . $q['first_name']) ?> · <?= e(App\Core\Time::local($q['created_at'])) ?></div><div class="pre-wrap"><?= e($q['body']) ?></div></div><?php endforeach; ?>
</div></div><?php endif; ?>
<?php if ($canReview): ?>
<form method="post" action="<?= e($base) ?>/review" class="card card-body mt-3 no-print"><?= $v->csrfField() ?>
  <label class="form-label" for="reason">Commentaire (obligatoire pour renvoyer)</label><input class="form-control mb-2" id="reason" name="reason" maxlength="255">
  <div class="d-flex gap-2"><button class="btn btn-ec" name="decision" value="approve" type="submit">Valider</button><button class="btn btn-outline-danger" name="decision" value="return" type="submit">Renvoyer à l'auteur</button></div></form>
<?php endif; ?>
<?php foreach ($rec['addenda'] as $a): ?>
  <div class="card mb-2 border-info"><div class="card-body"><div class="small text-muted">Addendum du <?= e(App\Core\Time::local($a['created_at'])) ?> — <?= e($a['author']) ?></div><p class="pre-wrap mb-0"><?= e($a['content']['text'] ?? '') ?></p></div></div>
<?php endforeach; ?>
<?php if ($mine): ?>
<div class="d-flex flex-wrap gap-2 no-print mt-3">
  <?php if ($rec['status'] === 'BROUILLON'): ?>
    <a class="btn btn-outline-secondary" href="<?= e($base) ?>/edit">Modifier</a>
    <?php if ($rec['kind'] === 'SEANCE' || $rec['kind'] === 'BILAN'): ?>
    <form method="post" action="<?= e($base) ?>/submit" data-confirm="Soumettre à relecture ? Vous ne pourrez plus modifier le contenu."><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Soumettre à relecture</button></form>
    <?php endif; ?>
    <?php if ($rec['kind'] !== 'SEANCE'): ?><form method="post" action="<?= e($base) ?>/validate" data-confirm="Valider ? L'écrit ne sera plus modifiable."><?= $v->csrfField() ?><button class="btn btn-<?= $rec['kind'] === 'BILAN' ? 'outline-secondary' : 'ec' ?>" type="submit">Valider<?= $rec['kind'] === 'BILAN' ? ' sans relecture' : '' ?></button></form><?php endif; ?>
    <form method="post" action="<?= e($base) ?>/delete" data-confirm="Supprimer ce brouillon ?"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Supprimer le brouillon</button></form>
  <?php elseif ($rec['status'] === 'SOUMIS'): ?>
    <div class="alert alert-warning w-100 mb-0">En attente de relecture : le contenu est figé.</div>
  <?php else: ?>
    <form method="post" action="<?= e($base) ?>/addendum" class="d-flex gap-2 w-100"><?= $v->csrfField() ?><textarea class="form-control" name="text" rows="2" required minlength="5" maxlength="10000" placeholder="Addendum (correction ou précision après validation)" aria-label="Addendum"></textarea><button class="btn btn-outline-secondary" type="submit">Ajouter</button></form>
    <?php if ($canShare && $rec['status'] === 'VALIDE'): $shared = $rec['visibility'] === 'PARENT'; ?>
    <form method="post" action="<?= e($base) ?>/share" class="d-flex gap-2 w-100" data-confirm="<?= $shared ? 'Retirer le partage aux parents ?' : 'Partager cet écrit aux parents ? Cet acte est journalisé.' ?>"><?= $v->csrfField() ?>
      <input type="hidden" name="share" value="<?= $shared ? '0' : '1' ?>"><input class="form-control" name="reason" required minlength="5" maxlength="255" placeholder="Motif du <?= $shared ? 'retrait' : 'partage' ?>" aria-label="Motif">
      <button class="btn btn-<?= $shared ? 'outline-secondary' : 'outline-warning' ?>" type="submit"><?= $shared ? 'Retirer le partage' : 'Partager aux parents' ?></button></form>
    <?php endif; ?>
  <?php endif; ?>
</div>
<?php endif; ?>
