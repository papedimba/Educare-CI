<?php /** @var App\Core\View $v */ ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Feuille de présence — formation « <?= e($w['title']) ?> », <?= e(fr_day($w['workshop_date'])) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($w['title']) ?></strong><?= $w['theme'] ? ' · ' . e($w['theme']) : '' ?> · <?= e($w['antenne_name']) ?> · <?= e(fr_day($w['workshop_date']) . ' ' . substr((string) $w['start_time'], 0, 5) . '–' . substr((string) $w['end_time'], 0, 5)) ?> · <?= e($w['status'] === 'PLANIFIE' ? 'Planifiée' : 'Annulée') ?></div>
  <div class="small text-muted">Lieu : <?= e((string) ($w['location'] ?? '—')) ?> · Formateur : <?= e((string) ($w['trainer_name'] ?? '—')) ?> · Places : <?= e((string) $w['capacity']) ?> · Tarif : <?= e((int) $w['fee'] > 0 ? number_format((int) $w['fee'], 0, ',', ' ') . ' FCFA' : 'gratuit') ?><?php if ($w['connection_url']): ?> · <a href="<?= e($w['connection_url']) ?>" target="_blank" rel="noopener noreferrer">Lien de connexion</a><?php endif; ?></div>
  <?php if ($canManage): ?><form method="post" action="/coaching/workshops/<?= e($w['uuid']) ?>/cancel" class="mt-2 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler la formation (les parents inscrits sont prévenus)</button></form><?php endif; ?>
</div></div>
<h2 class="h5">Inscrits</h2>
<form method="post" action="/coaching/workshops/<?= e($w['uuid']) ?>/attendance"><?= $v->csrfField() ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Responsable</th><th>Origine</th><th>Présence</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($regs as $x): ?><tr><td><?= e($x['last_name'] . ' ' . $x['first_name']) ?></td><td><?= e($x['registered_via'] === 'PORTAL' ? 'Portail' : 'Personnel') ?></td>
    <td><?php if ($canRecord): ?><span class="print-only"><?= e($attLabels[$x['attendance'] ?? ''] ?? '—') ?></span><select class="form-select w-auto no-print" name="status[<?= e($x['uuid']) ?>]" aria-label="Présence de <?= e($x['first_name'] . ' ' . $x['last_name']) ?>"><option value="">—</option><?php foreach ($attLabels as $k => $l): ?><option value="<?= e($k) ?>"<?= $x['attendance'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?php else: ?><?= e($attLabels[$x['attendance'] ?? ''] ?? '—') ?><?php endif; ?></td>
    <td class="text-end no-print"><?php if ($x['invoice_uuid']): ?><a class="btn btn-sm btn-outline-secondary" href="/finance/invoices/<?= e($x['invoice_uuid']) ?>">Facture</a>
      <?php elseif ($billing !== null): ?><div class="d-flex gap-1 mb-1 no-print"><select class="form-select form-select-sm w-auto" form="bill-<?= e($x['uuid']) ?>" name="payer" aria-label="Payeur" required><option value="">Payeur…</option><?php foreach ($billing['payers'] as $py): ?><option value="<?= e($py['uuid']) ?>"><?= e($py['name']) ?></option><?php endforeach; ?></select>
      <select class="form-select form-select-sm w-auto" form="bill-<?= e($x['uuid']) ?>" name="service" aria-label="Service" required><option value="">Service…</option><?php foreach ($billing['services'] as $sv): ?><option value="<?= e($sv['uuid']) ?>"><?= e($sv['label']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-outline-primary" form="bill-<?= e($x['uuid']) ?>" type="submit">Facturer</button></div><?php endif; ?>
      <?php if ($canManage): ?><button class="btn btn-sm btn-outline-danger" form="cancel-<?= e($x['uuid']) ?>" type="submit">Annuler</button><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if ($regs === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun inscrit.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canRecord && $regs !== []): ?><button class="btn btn-ec no-print" type="submit">Enregistrer l'appel</button><?php endif; ?>
</form>
<?php if ($billing !== null): foreach ($regs as $x): ?>
  <form id="bill-<?= e($x['uuid']) ?>" method="post" action="/coaching/registrations/<?= e($x['uuid']) ?>/bill"><?= $v->csrfField() ?><input type="hidden" name="workshop" value="<?= e($w['uuid']) ?>"></form>
<?php endforeach; endif; ?>
<?php if ($canManage): foreach ($regs as $x): ?>
  <form id="cancel-<?= e($x['uuid']) ?>" method="post" action="/coaching/registrations/<?= e($x['uuid']) ?>/cancel"><?= $v->csrfField() ?><input type="hidden" name="workshop" value="<?= e($w['uuid']) ?>"></form>
<?php endforeach; ?>
<form method="post" action="/coaching/workshops/<?= e($w['uuid']) ?>/registrations" class="d-flex gap-2 my-3 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto" name="guardian" aria-label="Responsable" required><option value="">Inscrire un responsable…</option><?php foreach ($guardians as $g): ?><option value="<?= e($g['uuid']) ?>"><?= e($g['last_name'] . ' ' . $g['first_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-ec" type="submit">Inscrire</button></form>
<?php endif; ?>
<div class="print-only print-signatures"><div>Le formateur<br>(signature)</div><div>La direction<br>(visa)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
