<?php /** @var App\Core\View $v */ ?>
<div class="card mx-auto cert-card"><div class="card-body text-center py-5">
  <img class="print-only mx-auto mb-2" src="/assets/img/logo.jpg" width="72" height="72" alt="">
  <p class="text-uppercase text-muted small mb-1">Établissement CESPSY · <?= e($c['antenne_name']) ?></p>
  <h2 class="h3 mb-4">Attestation de formation AESH</h2>
  <p class="mb-1">Il est attesté que</p>
  <p class="h4"><?= e($c['first_name'] . ' ' . $c['last_name']) ?></p>
  <p>a suivi et validé la formation d'accompagnant d'élèves en situation de handicap (<?= e($c['cohort_name']) ?>, du <?= e(fr_day($c['start_date'])) ?> au <?= e(fr_day($c['end_date'])) ?>) avec une moyenne de <?= e(number_format((int) $c['result_average'] / 100, 2, ',', '')) ?> / 20.</p>
  <p class="small text-muted">N° <?= e($c['number']) ?> · délivrée le <?= e(fr_dt($c['issued_at'])) ?></p>
  <?php if ($c['revoked_at'] !== null): ?><p class="text-danger fw-bold">ATTESTATION RÉVOQUÉE le <?= e(fr_dt($c['revoked_at'])) ?> — <?= e($c['revoke_reason']) ?></p><?php endif; ?>
  <div class="print-only print-signatures"><div>Le directeur<br><span>Signature et cachet</span></div></div>
</div></div>
<div class="text-center mt-3 no-print"><a class="btn btn-outline-secondary" href="/aesh/enrollments/<?= e($c['enrollment_uuid']) ?>">Retour à l'apprenant</a></div>
<?php if ($canValidate && $c['revoked_at'] === null): ?>
<form method="post" action="/aesh/certificates/<?= e($c['uuid']) ?>/revoke" class="d-flex gap-2 justify-content-center mt-3 no-print"><?= $v->csrfField() ?>
  <input class="form-control w-auto" name="reason" placeholder="Motif de révocation" aria-label="Motif de révocation" minlength="5" maxlength="255" required><button class="btn btn-outline-danger" type="submit">Révoquer</button></form>
<?php endif; ?>
