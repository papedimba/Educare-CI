<?php /** @var App\Core\View $v */ ?>
<p><a href="/portal" class="small">← Mes enfants</a></p>
<h1 class="h4">Notifications WhatsApp</h1>
<p>Recevez sur WhatsApp un simple message d'alerte lorsqu'une nouvelle information est disponible dans votre espace parent. <strong>Le message ne contient aucune information sur votre enfant</strong> : le détail reste dans l'espace parent, après connexion.</p>
<?php if (!$available): ?>
  <div class="alert alert-light border">Ce service n'est pas encore disponible. Vos notifications restent dans votre espace parent (et par e-mail si vous l'avez choisi).</div>
<?php elseif ($consent === null): ?>
  <form method="post" action="/portal/whatsapp/start" class="row g-2"><?= $v->csrfField() ?>
    <div class="col-md-5"><label class="form-label" for="phone">Votre numéro WhatsApp (format international)</label><input class="form-control" id="phone" name="phone" type="tel" placeholder="+225 01 02 03 04 05" maxlength="30" required></div>
    <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="agree" required><label class="form-check-label" for="agree">J'accepte de recevoir ces messages d'alerte sur ce numéro. Je peux me désabonner à tout moment ici ou en répondant STOP.</label></div></div>
    <div class="col-12"><button class="btn btn-ec" type="submit">Recevoir un code de vérification</button></div>
  </form>
<?php elseif ($consent['status'] === 'PENDING'): ?>
  <div class="alert alert-info">Un code à 6 chiffres a été envoyé au <?= e($consent['phone_masked']) ?>. Il est valable 10 minutes.</div>
  <form method="post" action="/portal/whatsapp/confirm" class="d-flex gap-2 mb-3"><?= $v->csrfField() ?>
    <input class="form-control w-auto" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" aria-label="Code reçu" required>
    <button class="btn btn-ec" type="submit">Valider</button></form>
  <form method="post" action="/portal/whatsapp/stop"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-secondary" type="submit">Annuler</button></form>
<?php else: ?>
  <div class="alert alert-success">WhatsApp est activé sur le <?= e($consent['phone_masked']) ?> depuis le <?= e(substr((string) fr_dt($consent['activated_at']), 0, 10)) ?>.</div>
  <form method="post" action="/portal/whatsapp/stop"><?= $v->csrfField() ?><button class="btn btn-outline-danger" type="submit">Désactiver WhatsApp</button></form>
<?php endif; ?>
