<?php /** @var App\Core\View $v */ ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <span class="badge text-bg-<?= $configured ? 'success' : 'secondary' ?>"><?= $configured ? 'Prestataire configuré' : 'Prestataire non configuré (aucun envoi)' ?></span>
  <span class="badge text-bg-<?= $webhook ? 'success' : 'warning' ?>"><?= $webhook ? 'Webhook configuré' : 'Webhook non configuré : aucune confirmation de remise' ?></span>
  <span class="badge text-bg-info"><?= (int) $o['active'] ?> responsable(s) abonné(s)</span>
</div>
<h2 class="h5">Messages des 30 derniers jours</h2>
<div class="table-responsive"><table class="table table-sm w-auto"><tbody>
  <?php foreach ($labels as $k => $l): ?><tr><td><?= e($l) ?></td><td class="text-end"><?= (int) $o['counts'][$k] ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<p class="small text-muted">« Acceptée » signifie seulement que WhatsApp a reçu le message ; « remise » et « lue » ne s'affichent que sur confirmation signée du prestataire.</p>
<?php if ($o['failed'] !== []): ?>
<h2 class="h5">Derniers échecs</h2>
<ul class="small"><?php foreach ($o['failed'] as $f): ?><li><?= e(fr_dt($f['created_at']) . ' · ' . ($f['kind'] === 'CODE' ? 'code de vérification' : 'notification') . ' · ' . ($f['error'] ?? '—')) ?></li><?php endforeach; ?></ul>
<?php endif; ?>
<h2 class="h5">Consentements</h2>
<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Responsable</th><th>Numéro</th><th>Statut</th><th></th></tr></thead><tbody>
  <?php foreach ($o['consents'] as $c): ?><tr><td><?= e($c['name']) ?></td><td><?= e($c['phone']) ?></td><td><?= e($c['status'] === 'ACTIVE' ? 'Actif' : 'En attente de code') ?></td>
    <td class="text-end"><?php if ($canManage): ?><form method="post" action="/whatsapp/consents/<?= e($c['uuid']) ?>/revoke" class="m-0"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Retirer</button></form><?php endif; ?></td></tr><?php endforeach; ?>
  <?php if ($o['consents'] === []): ?><tr><td colspan="4" class="text-center text-muted">Aucun consentement.</td></tr><?php endif; ?>
</tbody></table></div>
