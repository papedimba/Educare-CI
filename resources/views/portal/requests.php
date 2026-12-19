<?php $err = static fn (string $k): string => isset($errors[$k]) ? ' is-invalid' : ''; ?>
<?php if ($kinds !== []): ?>
<form method="post" action="/portal/children/<?= e($link['uuid']) ?>/requests" class="card card-body mb-4">
  <?= $v->csrfField() ?>
  <?php if ($errors): ?><div class="alert alert-danger"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
  <div class="row g-2">
    <div class="col-md-4"><label class="form-label" for="kind">Type</label><select class="form-select<?= $err('kind') ?>" id="kind" name="kind" required><?php foreach ($kinds as $k => $l): ?><option value="<?= e($k) ?>"<?= ($input['kind'] ?? '') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-8"><label class="form-label" for="subject">Objet</label><input class="form-control<?= $err('subject') ?>" id="subject" name="subject" maxlength="160" required value="<?= e($input['subject'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label" for="preferred_at">Date / créneau souhaité (rendez-vous)</label><input class="form-control" id="preferred_at" name="preferred_at" maxlength="60" value="<?= e($input['preferred_at'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label" for="message">Message</label><textarea class="form-control<?= $err('message') ?>" id="message" name="message" rows="4" maxlength="3000" required><?= e($input['message'] ?? '') ?></textarea></div>
  </div>
  <button class="btn btn-primary mt-3 align-self-start" type="submit">Envoyer la demande</button>
</form>
<?php else: ?><div class="alert alert-secondary">Vous ne pouvez pas faire de demande pour cet enfant. Contactez le secrétariat.</div><?php endif; ?>
<h2 class="h6">Historique</h2>
<?php foreach ($rows as $q): ?>
<div class="card mb-2"><div class="card-body">
  <div class="d-flex justify-content-between"><strong><?= e($q['subject']) ?></strong><span class="badge text-bg-secondary"><?= e($statuses[$q['status']] ?? $q['status']) ?></span></div>
  <div class="small text-muted"><?= e(App\Services\Portal\PortalRequestService::KINDS[$q['kind']] ?? $q['kind']) ?> · <?= e(App\Core\Time::local($q['created_at'])) ?></div>
  <?php if ($q['response'] !== ''): ?><div class="mt-2 border-top pt-2 pre-wrap"><strong>Réponse :</strong> <?= e($q['response']) ?></div><?php endif; ?>
</div></div>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="text-muted">Aucune demande.</p><?php endif; ?>
