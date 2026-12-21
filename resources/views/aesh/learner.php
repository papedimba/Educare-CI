<?php /** @var App\Core\View $v */
$fmt = static fn (?int $h): string => $h === null ? '—' : number_format($h / 100, 2, ',', '') . ' / 20'; ?>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($e['last_name'] . ' ' . $e['first_name']) ?></strong> · <?= e($enrLabels[$e['status']] ?? $e['status']) ?> · <a href="/aesh/cohorts/<?= e($e['cohort_uuid']) ?>"><?= e($e['cohort_name']) ?></a></div>
  <div class="small text-muted"><?= e($e['phone']) ?><?= $e['email'] ? ' · ' . e($e['email']) : '' ?><?= $e['decision_reason'] ? ' · motif : ' . e($e['decision_reason']) : '' ?></div>
  <?php if ($e['notes'] !== ''): ?><div class="mt-2 pre-wrap small"><?= e($e['notes']) ?></div><?php endif; ?>
</div></div>

<?php if ($e['status'] === 'CANDIDAT' && $canManage): ?>
<div class="card mb-3 no-print"><div class="card-header">Décision sur la candidature</div><div class="card-body">
<form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/decision" class="row g-2"><?= $v->csrfField() ?>
  <div class="col-md-6"><label class="form-label" for="reason">Motif (obligatoire pour un refus)</label><input class="form-control" id="reason" name="reason" maxlength="255"></div>
  <div class="col-md-6 d-flex align-items-end gap-2"><button class="btn btn-success" name="decision" value="admit" type="submit">Admettre</button><button class="btn btn-outline-danger" name="decision" value="refuse" type="submit">Refuser</button></div>
</form></div></div>
<?php endif; ?>

<?php if ($e['status'] === 'ADMIS'): ?>
<h2 class="h5">Présence et notes</h2>
<p>Présence : <?= e($attendance['total'] === 0 ? 'aucun appel' : $attendance['present'] . ' / ' . $attendance['total'] . ' séances') ?></p>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Évaluation</th><th>Note</th><th>Sur 20</th><th>Coef.</th></tr></thead><tbody>
  <?php foreach ($summary['rows'] as $r): ?><tr><td><?= e($r['title']) ?></td><td><?= e($r['score'] === null ? '—' : number_format((int) $r['score'] / 100, 2, ',', '') . ' / ' . $r['max_score']) ?></td><td><?= e($fmt($r['on20'] ?? null)) ?></td><td><?= e((string) $r['weight']) ?></td></tr><?php endforeach; ?>
  <?php if ($summary['rows'] === []): ?><tr><td colspan="4" class="text-muted">Aucune évaluation.</td></tr><?php endif; ?>
</tbody></table></div>
<p>Moyenne des évaluations : <strong><?= e($fmt($summary['average'])) ?></strong> · note de stage : <?= e($fmt($summary['evaluation'])) ?> · soutenance : <?= e($fmt($summary['defense'])) ?> <span class="text-muted">(seuil de réussite : 10 / 20 à chaque volet)</span></p>

<h2 class="h5">Stages, rapport et soutenance</h2>
<?php foreach ($internships as $i): ?>
  <div class="card mb-2"><div class="card-body">
    <div><strong><?= e($i['structure_name']) ?></strong><?= $i['tutor_name'] ? ' · tuteur : ' . e($i['tutor_name']) : '' ?> · <?= e(fr_day($i['start_date']) . ' → ' . fr_day($i['end_date'])) ?></div>
    <?php if ($canTeach && $e['result_validated_at'] === null): ?>
    <form method="post" action="/aesh/internships/<?= e($i['uuid']) ?>" class="row g-2 mt-1 no-print"><?= $v->csrfField() ?><input type="hidden" name="enrollment" value="<?= e($e['uuid']) ?>">
      <div class="col-md-2"><label class="form-label small" for="st<?= e($i['uuid']) ?>">Statut</label><select class="form-select form-select-sm" id="st<?= e($i['uuid']) ?>" name="status"><?php foreach ($istatuses as $k => $l): ?><option value="<?= e($k) ?>"<?= $i['status'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-2"><label class="form-label small">Note de stage</label><input class="form-control form-control-sm" name="evaluation_score" value="<?= e($i['evaluation_score'] === null ? '' : number_format((int) $i['evaluation_score'] / 100, 2, ',', '')) ?>"></div>
      <div class="col-md-2"><label class="form-label small">Rapport déposé le</label><input class="form-control form-control-sm" type="date" name="report_submitted_on" value="<?= e((string) $i['report_submitted_on']) ?>"></div>
      <div class="col-md-2"><label class="form-label small">Soutenance le</label><input class="form-control form-control-sm" type="date" name="defense_date" value="<?= e((string) $i['defense_date']) ?>"></div>
      <div class="col-md-2"><label class="form-label small">Note soutenance</label><input class="form-control form-control-sm" name="defense_score" value="<?= e($i['defense_score'] === null ? '' : number_format((int) $i['defense_score'] / 100, 2, ',', '')) ?>"></div>
      <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-outline-secondary w-100" type="submit">Enregistrer</button></div></form>
    <?php else: ?><div class="small"><?= e(($istatuses[$i['status']] ?? $i['status']) . ' · stage ' . $fmt($i['evaluation_score'] === null ? null : (int) $i['evaluation_score']) . ' · soutenance ' . $fmt($i['defense_score'] === null ? null : (int) $i['defense_score'])) ?></div><?php endif; ?>
  </div></div>
<?php endforeach; ?>
<?php if ($internships === []): ?><p class="text-muted">Aucun stage.</p><?php endif; ?>
<?php if ($canManage && $e['result_validated_at'] === null): ?>
<form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/internships" class="row g-2 mb-3 no-print"><?= $v->csrfField() ?>
  <div class="col-md-4"><input class="form-control" name="structure_name" placeholder="Structure d'accueil" aria-label="Structure d'accueil" maxlength="160" required></div>
  <div class="col-md-3"><input class="form-control" name="tutor_name" placeholder="Tuteur" aria-label="Tuteur" maxlength="120"></div>
  <div class="col-md-2"><input class="form-control" type="date" name="start_date" aria-label="Début" required></div>
  <div class="col-md-2"><input class="form-control" type="date" name="end_date" aria-label="Fin" required></div>
  <div class="col-md-1"><button class="btn btn-outline-secondary w-100" type="submit">+</button></div></form>
<?php endif; ?>

<h2 class="h5">Résultat final</h2>
<?php if ($e['result'] === null): ?>
  <p class="text-muted"><?= $summary['blockers'] === [] ? 'Prêt : le calcul proposera « ' . e($summary['suggested'] === 'REUSSI' ? 'Réussi' : 'Ajourné') . ' ».' : 'Incalculable : ' . e(implode(', ', $summary['blockers'])) . '.' ?></p>
  <?php if ($canTeach || $canManage): ?><form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/propose" class="no-print"><?= $v->csrfField() ?><button class="btn btn-outline-primary" type="submit"<?= $summary['blockers'] === [] ? '' : ' disabled' ?>>Calculer et proposer le résultat</button></form><?php endif; ?>
<?php else: ?>
  <p><strong><?= e($e['result'] === 'REUSSI' ? 'Réussi' : 'Ajourné') ?></strong> (<?= e($fmt((int) $e['result_average'])) ?>) · <?= $e['result_validated_at'] === null ? 'en attente de validation par une autre personne habilitée' : 'validé le ' . e($e['result_validated_at']) ?></p>
  <?php if ($e['result_validated_at'] === null && $canValidate && (int) $e['result_proposed_by'] !== $me): ?><form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/validate" class="no-print"><?= $v->csrfField() ?><button class="btn btn-success" type="submit">Valider le résultat</button></form><?php endif; ?>
  <?php if ($e['result_validated_at'] !== null && $e['result'] === 'REUSSI' && $canValidate && $certificate === null): ?><form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/certificate" class="no-print"><?= $v->csrfField() ?><button class="btn btn-ec" type="submit">Délivrer l'attestation</button></form><?php endif; ?>
  <?php if ($certificate !== null): ?><p><a href="/aesh/certificates/<?= e($certificate['uuid']) ?>">Attestation <?= e($certificate['number']) ?></a><?= $certificate['revoked_at'] !== null ? ' (révoquée)' : '' ?></p><?php endif; ?>
<?php endif; ?>

<h2 class="h5 mt-4">Paiement</h2>
<?php if ($e['invoice_uuid'] !== null): ?>
  <p>Facture (<?= e($e['invoice_status']) ?>) : <?= e(App\Core\Money::format((int) $e['paid_total']) . ' payé sur ' . App\Core\Money::format((int) $e['total'])) ?> · <a href="/finance/invoices/<?= e($e['invoice_uuid']) ?>">Ouvrir la facture</a></p>
<?php elseif ($v->can('billing.manage')): ?>
  <form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/bill" class="d-flex gap-2 no-print"><?= $v->csrfField() ?><select class="form-select w-auto" name="service" aria-label="Service Formation" required><option value="">Service Formation…</option><?php foreach ($services as $sv): ?><option value="<?= e($sv['uuid']) ?>"><?= e($sv['label']) ?></option><?php endforeach; ?></select><button class="btn btn-outline-secondary" type="submit">Créer le brouillon de facture</button></form>
<?php else: ?><p class="text-muted">Pas encore facturé.</p><?php endif; ?>

<?php if ($canManage && $e['result_validated_at'] === null): ?>
<div class="card border-warning mt-4 no-print"><div class="card-header">Abandon</div><div class="card-body"><form method="post" action="/aesh/enrollments/<?= e($e['uuid']) ?>/abandon" class="d-flex gap-2"><?= $v->csrfField() ?>
  <input class="form-control" name="reason" placeholder="Motif (obligatoire)" aria-label="Motif de l'abandon" minlength="5" maxlength="255" required><button class="btn btn-outline-danger" type="submit">Enregistrer l'abandon</button></form></div></div>
<?php endif; ?>
<?php endif; ?>
