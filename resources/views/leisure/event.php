<?php /** @var App\Core\View $v */ ?>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Feuille de présence — <?= e($ev['title']) ?>, <?= e(fr_day($ev['event_date'])) ?></div></div>
<div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="card mb-3"><div class="card-body">
  <div><strong><?= e($ev['title']) ?></strong> · <?= e($kinds[$ev['kind']] ?? $ev['kind']) ?> · <?= e($ev['antenne_name']) ?> · <?= e(fr_day($ev['event_date']) . ' ' . substr((string) $ev['start_time'], 0, 5) . '–' . substr((string) $ev['end_time'], 0, 5)) ?> · <?= e($ev['status'] === 'PLANIFIE' ? 'Planifié' : 'Annulé') ?></div>
  <?php if ($ev['location']): ?><div class="small">Lieu : <?= e($ev['location']) ?></div><?php endif; ?>
  <?php if ($ev['description']): ?><div class="small pre-wrap"><?= e($ev['description']) ?></div><?php endif; ?>
  <div class="small">Tarif : <?= e((int) $ev['fee'] > 0 ? number_format((int) $ev['fee'], 0, ',', ' ') . ' FCFA' : 'gratuit') ?></div>
  <div class="small text-muted">Autorisation parentale : <?= (int) $ev['needs_authorization'] === 1 ? 'exigée pour être déclaré présent' : 'non exigée' ?> · Encadrants : <?= e($staff === [] ? 'aucun' : implode(', ', array_column($staff, 'display_name'))) ?></div>
  <?php if ($canManage): ?>
  <form method="post" action="/leisure/events/<?= e($ev['uuid']) ?>/staff" class="d-flex gap-2 mt-2 no-print"><?= $v->csrfField() ?>
    <select class="form-select w-auto" name="user" aria-label="Encadrant" required><option value="">Ajouter un encadrant…</option><?php foreach ($staffCandidates as $u): ?><option value="<?= e($u['uuid']) ?>"><?= e($u['display_name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-outline-secondary" type="submit">Ajouter</button></form>
  <form method="post" action="/leisure/events/<?= e($ev['uuid']) ?>/cancel" class="mt-2 no-print"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Annuler l'événement (les parents sont prévenus)</button></form>
  <?php endif; ?>
</div></div>

<h2 class="h5">Inscriptions</h2>
<form method="post" action="/leisure/events/<?= e($ev['uuid']) ?>/attendance"><?= $v->csrfField() ?>
<div class="table-responsive"><table class="table align-middle"><thead><tr><th>Enfant</th><th>Autorisation parentale</th><th>Présence</th><th class="no-print">Facture</th><th class="no-print"></th></tr></thead><tbody>
  <?php foreach ($regs as $x): ?><tr><td><?= e($x['matricule'] . ' · ' . $x['last_name'] . ' ' . $x['first_name']) ?></td>
    <td><?= e($authLabels[$x['authorization_status']] ?? $x['authorization_status']) ?>
      <?php if ($canManage): ?>
        <div class="d-flex gap-1 mt-1 no-print">
          <select class="form-select form-select-sm w-auto" form="auth-<?= e($x['uuid']) ?>" name="guardian" aria-label="Responsable" required><option value="">Responsable…</option><?php foreach ($guardians[$x['child_uuid']] ?? [] as $g): ?><option value="<?= e($g['uuid']) ?>"><?= e($g['last_name'] . ' ' . $g['first_name']) ?></option><?php endforeach; ?></select>
          <select class="form-select form-select-sm w-auto" form="auth-<?= e($x['uuid']) ?>" name="decision" aria-label="Décision"><option value="OBTENUE">Obtenue</option><option value="REFUSEE">Refusée</option></select>
          <button class="btn btn-sm btn-outline-primary" form="auth-<?= e($x['uuid']) ?>" type="submit">Consigner</button>
        </div>
      <?php endif; ?></td>
    <td><?php if ($canAnimate): ?><span class="print-only"><?= e($attLabels[$x['attendance'] ?? ''] ?? '—') ?></span><select class="form-select w-auto no-print" name="status[<?= e($x['uuid']) ?>]" aria-label="Présence de <?= e($x['first_name'] . ' ' . $x['last_name']) ?>"><option value="">—</option><?php foreach ($attLabels as $k => $l): ?><option value="<?= e($k) ?>"<?= $x['attendance'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?php else: ?><?= e($attLabels[$x['attendance'] ?? ''] ?? '—') ?><?php endif; ?></td>
    <td class="no-print"><?php if ($x['invoice_uuid']): ?><a href="/finance/invoices/<?= e($x['invoice_uuid']) ?>">Brouillon / facture</a><?php elseif ($billing !== null && (int) $ev['fee'] > 0): ?>
      <div class="d-flex gap-1 no-print"><select class="form-select form-select-sm w-auto" form="bill-<?= e($x['uuid']) ?>" name="payer" aria-label="Payeur" required><option value="">Payeur…</option><?php foreach ($billing['payers'] as $py): ?><option value="<?= e($py['uuid']) ?>"><?= e($py['name']) ?></option><?php endforeach; ?></select>
      <select class="form-select form-select-sm w-auto" form="bill-<?= e($x['uuid']) ?>" name="service" aria-label="Service" required><option value="">Service…</option><?php foreach ($billing['services'] as $sv): ?><option value="<?= e($sv['uuid']) ?>"><?= e($sv['label']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-outline-primary" form="bill-<?= e($x['uuid']) ?>" type="submit">Facturer</button></div><?php else: ?>—<?php endif; ?></td>
    <td class="text-end no-print"><?php if ($canManage): ?><button class="btn btn-sm btn-outline-danger" form="cancel-<?= e($x['uuid']) ?>" type="submit">Annuler</button><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if ($regs === []): ?><tr><td colspan="5" class="text-center text-muted">Aucun inscrit.</td></tr><?php endif; ?>
</tbody></table></div>
<?php if ($canAnimate && $regs !== []): ?><button class="btn btn-ec no-print" type="submit">Enregistrer l'appel</button><?php endif; ?>
</form>
<?php if ($billing !== null): foreach ($regs as $x): ?>
  <form id="bill-<?= e($x['uuid']) ?>" method="post" action="/leisure/registrations/<?= e($x['uuid']) ?>/bill"><?= $v->csrfField() ?><input type="hidden" name="event" value="<?= e($ev['uuid']) ?>"></form>
<?php endforeach; endif; ?>
<?php if ($canManage): foreach ($regs as $x): ?>
  <form id="auth-<?= e($x['uuid']) ?>" method="post" action="/leisure/registrations/<?= e($x['uuid']) ?>/authorization"><?= $v->csrfField() ?><input type="hidden" name="event" value="<?= e($ev['uuid']) ?>"></form>
  <form id="cancel-<?= e($x['uuid']) ?>" method="post" action="/leisure/registrations/<?= e($x['uuid']) ?>/cancel"><?= $v->csrfField() ?><input type="hidden" name="event" value="<?= e($ev['uuid']) ?>"></form>
<?php endforeach; ?>
<form method="post" action="/leisure/events/<?= e($ev['uuid']) ?>/registrations" class="d-flex gap-2 my-3 no-print"><?= $v->csrfField() ?>
  <select class="form-select w-auto" name="child" aria-label="Enfant" required><option value="">Inscrire un enfant…</option><?php foreach ($childCandidates as $c): ?><option value="<?= e($c['uuid']) ?>"><?= e($c['matricule'] . ' · ' . $c['last_name'] . ' ' . $c['first_name']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-ec" type="submit">Inscrire</button></form>
<?php endif; ?>
<div class="print-only print-signatures"><div>L'encadrant<br>(signature)</div><div>La direction<br>(visa)</div></div>
<p class="print-only small">Document édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
