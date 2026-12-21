<?php /** @var App\Core\View $v */ ?>
<form method="get" action="/boarding/staff" class="d-flex gap-2 mb-3 no-print"><input class="form-control w-auto" type="date" name="from" value="<?= e($from) ?>" aria-label="Début de la période"><button class="btn btn-outline-secondary" type="submit">Afficher 14 jours</button></form>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Date</th><th>Poste</th><th>Agent</th><th>Antenne</th><th>Pointage</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $s): ?>
    <tr><td><?= e(fr_day($s['shift_date'])) ?></td><td><?= e($types[$s['shift_type']] ?? $s['shift_type']) ?></td><td><?= e($s['display_name']) ?></td><td><?= e($s['antenne_name']) ?></td>
      <td><span class="badge text-bg-<?= $s['status'] === 'PRESENT' ? 'success' : ($s['status'] === 'ABSENT' ? 'danger' : 'secondary') ?>"><?= e($statuses[$s['status']] ?? $s['status']) ?></span></td>
      <td class="text-end"><div class="d-flex flex-wrap gap-1 justify-content-end">
        <?php if ($s['shift_date'] <= $today): foreach (['PRESENT' => 'Présent', 'ABSENT' => 'Absent'] as $k => $l): ?>
          <form method="post" action="/boarding/staff/<?= e($s['uuid']) ?>/status"><?= $v->csrfField() ?><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="status" value="<?= e($k) ?>"><button class="btn btn-sm btn-outline-secondary" type="submit"><?= e($l) ?></button></form>
        <?php endforeach; endif; ?>
        <?php if ($s['status'] === 'PREVU'): ?><form method="post" action="/boarding/staff/<?= e($s['uuid']) ?>/remove"><?= $v->csrfField() ?><input type="hidden" name="from" value="<?= e($from) ?>"><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button></form><?php endif; ?>
      </div></td></tr>
  <?php endforeach; ?>
  <?php if ($rows === []): ?><tr><td colspan="6" class="text-center text-muted">Aucun poste planifié sur cette période.</td></tr><?php endif; ?>
</tbody></table></div>
<div class="card no-print"><div class="card-header">Planifier un poste</div><div class="card-body">
<?php foreach ($candidates as $c): ?>
  <form method="post" action="/boarding/staff" class="row g-2 mb-2"><?= $v->csrfField() ?><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="antenne" value="<?= e($c['antenne']['uuid']) ?>">
    <div class="col-12 fw-semibold"><?= e($c['antenne']['name']) ?></div>
    <div class="col-md-4"><select class="form-select" name="user" aria-label="Agent" required><option value="">Agent…</option><?php foreach ($c['users'] as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><input class="form-control" type="date" name="shift_date" aria-label="Date" required></div>
    <div class="col-md-3"><select class="form-select" name="shift_type" aria-label="Poste"><?php foreach ($types as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><button class="btn btn-ec w-100" type="submit">Planifier</button></div>
  </form>
<?php endforeach; ?>
</div></div>
