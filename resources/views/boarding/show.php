<?php /** @var App\Core\View $v */
$err = static fn (string $k): string => isset($errors[$k]) ? '<div class="invalid-feedback d-block">' . e($errors[$k]) . '</div>' : ''; ?>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($adm['first_name'] . ' ' . $adm['last_name']) ?></strong> · <?= e($adm['matricule']) ?> · <?= e($adm['antenne_name']) ?></div>
  <div class="small text-muted">Entrée le <?= e(fr_day($adm['start_date'])) ?><?= $adm['status'] === 'ENDED' ? ' · sortie le ' . e((string) $adm['end_date']) . ' (' . e((string) $adm['end_reason']) . ')' : ' · admission en cours' ?></div>
  <?php if ($adm['notes'] !== ''): ?><div class="mt-2 pre-wrap small"><?= e($adm['notes']) ?></div><?php endif; ?>
</div></div>
<?php if ($v->can('boarding.report') && $adm['status'] === 'ACTIVE'): ?><p class="no-print"><a class="btn btn-sm btn-outline-secondary" href="/boarding/admissions/<?= e($adm['uuid']) ?>/reports/new">Rédiger un rapport pour la famille</a></p><?php endif; ?>
<?php if ($errors !== [] && isset($errors['admission'])): ?><div class="alert alert-danger"><?= e($errors['admission']) ?></div><?php endif; ?>

<?php if ($canLog): ?>
<div class="card mb-3 no-print"><div class="card-header">Nouvelle entrée</div><div class="card-body">
<form method="post" action="/boarding/admissions/<?= e($adm['uuid']) ?>/entries"><?= $v->csrfField() ?>
  <div class="row g-2">
    <div class="col-md-4"><label class="form-label" for="kind">Type</label><select class="form-select" id="kind" name="kind" required>
      <?php foreach ($kinds as $k => $label): if ($k === 'SANTE' && !$canHealth) { continue; } ?><option value="<?= e($k) ?>"<?= ($in['kind'] ?? '') === $k ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select><?= $err('kind') ?></div>
    <div class="col-md-4"><label class="form-label" for="entry_date">Date</label><input class="form-control" type="date" id="entry_date" name="entry_date" value="<?= e((string) ($in['entry_date'] ?? gmdate('Y-m-d'))) ?>"><?= $err('entry_date') ?></div>
    <div class="col-md-4"><label class="form-label" for="visibility">Visibilité</label><select class="form-select" id="visibility" name="visibility">
      <option value="TEAM">Équipe seulement</option><option value="PARENT"<?= ($in['visibility'] ?? '') === 'PARENT' ? ' selected' : '' ?>>Partagé aux parents (repas, sommeil, activité)</option></select><?= $err('visibility') ?></div>
  </div>
  <div class="mt-2"><label class="form-label" for="text">Observation</label><textarea class="form-control" id="text" name="text" rows="3" maxlength="2000" required><?= e((string) ($in['text'] ?? '')) ?></textarea><?= $err('text') ?>
    <div class="form-text">Faits observés uniquement ; aucun diagnostic. Une entrée ne se modifie pas : pour corriger, ajoutez une entrée « rectificative ».</div></div>
  <div class="mt-2"><label class="form-label" for="corrects">Rectifie l'entrée (facultatif)</label><select class="form-select" id="corrects" name="corrects"><option value="">—</option>
    <?php foreach ($entries as $e): ?><option value="<?= e($e['uuid']) ?>"><?= e(fr_day($e['entry_date']) . ' · ' . ($kinds[$e['kind']] ?? $e['kind'])) ?></option><?php endforeach; ?></select><?= $err('corrects') ?></div>
  <button class="btn btn-ec mt-3" type="submit">Enregistrer</button>
</form></div></div>
<?php endif; ?>

<h2 class="h5">Suivi quotidien (60 derniers jours)</h2>
<div class="list-group mb-4">
  <?php foreach ($entries as $e): ?>
    <div class="list-group-item">
      <div class="d-flex flex-wrap gap-2 align-items-center">
        <span class="badge text-bg-<?= $e['kind'] === 'INCIDENT' ? 'danger' : ($e['kind'] === 'SANTE' ? 'warning' : 'secondary') ?>"><?= e($kinds[$e['kind']] ?? $e['kind']) ?></span>
        <span class="small text-muted"><?= e(fr_day($e['entry_date'])) ?> · <?= e($e['author']) ?></span>
        <?php if ($e['visibility'] === 'PARENT'): ?><span class="badge text-bg-info">Partagé aux parents</span><?php endif; ?>
        <?php if ((int) $e['corrected'] === 1): ?><span class="badge text-bg-light border">Rectifiée</span><?php endif; ?>
        <?php if ($e['corrects_uuid']): ?><span class="badge text-bg-light border">Rectificative</span><?php endif; ?>
      </div>
      <div class="mt-1 pre-wrap"><?= e($e['text']) ?></div>
      <?php if ($canShare && $e['kind'] !== 'SANTE'): ?>
        <form method="post" action="/boarding/entries/<?= e($e['uuid']) ?>/share" class="d-flex flex-wrap gap-2 mt-2 no-print"><?= $v->csrfField() ?>
          <input type="hidden" name="admission" value="<?= e($adm['uuid']) ?>"><input type="hidden" name="share" value="<?= $e['visibility'] === 'PARENT' ? '0' : '1' ?>">
          <input class="form-control form-control-sm w-auto" name="reason" placeholder="Motif (obligatoire)" aria-label="Motif du partage ou du retrait" minlength="5" maxlength="255" required>
          <button class="btn btn-sm btn-outline-secondary" type="submit"><?= $e['visibility'] === 'PARENT' ? 'Retirer aux parents' : 'Partager aux parents' ?></button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($entries === []): ?><div class="list-group-item text-muted">Aucune entrée.</div><?php endif; ?>
</div>

<h2 class="h5">Présences de nuit (30 derniers jours)</h2>
<p><?php foreach ($nights as $n): ?><span class="badge text-bg-<?= $n['status'] === 'PRESENT' ? 'success' : 'secondary' ?> me-1"><?= e(fr_day($n['night_date']) . ' ' . ($nightLabels[$n['status']] ?? $n['status'])) ?></span><?php endforeach; ?><?= $nights === [] ? '<span class="text-muted">Aucune.</span>' : '' ?></p>

<?php if ($canManage): ?>
<div class="card border-warning no-print"><div class="card-header">Clôturer l'admission</div><div class="card-body">
<form method="post" action="/boarding/admissions/<?= e($adm['uuid']) ?>/end" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-3"><label class="form-label" for="end_date">Date de sortie</label><input class="form-control" type="date" id="end_date" name="end_date" value="<?= e(gmdate('Y-m-d')) ?>" required><?= $err('end_date') ?></div>
  <div class="col-md-6"><label class="form-label" for="reason">Motif</label><input class="form-control" id="reason" name="reason" minlength="5" maxlength="255" required><?= $err('reason') ?></div>
  <div class="col-md-3 d-flex align-items-end"><button class="btn btn-outline-danger" type="submit">Clôturer</button></div>
</form></div></div>
<?php endif; ?>
