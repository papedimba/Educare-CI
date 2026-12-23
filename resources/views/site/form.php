<?php /** @var App\Core\View $v */
$o = static fn (string $k): string => (string) ($old[$k] ?? '');
$err = static fn (string $k): string => $errors[$k] ?? '';
?>
<?php $bannerKey = ['CONTACT' => 'contact-form', 'PREINSCRIPTION' => 'preinscription', 'RDV' => 'rendez-vous'][$kind]; $bannerTitle = (string) $title; require __DIR__ . '/_banner.php'; ?>
<div class="container py-4">
<?php if ($errors !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<div class="alert alert-info small">Ne décrivez ici aucune information de santé ni de diagnostic : le personnel vous les demandera lors du rendez-vous.</div>
<form method="post" action="/site/formulaires/<?= e(['CONTACT' => 'contact', 'PREINSCRIPTION' => 'preinscription', 'RDV' => 'rendez-vous'][$kind]) ?>" class="row g-3">
  <?= $v->csrfField() ?>
  <input type="hidden" name="_t" value="<?= e($token) ?>">
  <div class="hp" aria-hidden="true"><label>Site web<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
  <div class="col-md-6"><label class="form-label" for="name">Votre nom</label><input class="form-control" id="name" name="name" maxlength="100" value="<?= e($o('name')) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="phone">Téléphone</label><input class="form-control" id="phone" name="phone" type="tel" maxlength="30" value="<?= e($o('phone')) ?>"></div>
  <div class="col-md-3"><label class="form-label" for="email">E-mail</label><input class="form-control" id="email" name="email" type="email" maxlength="150" value="<?= e($o('email')) ?>"></div>
  <?php if ($kind !== 'CONTACT' && $antennes !== []): ?>
  <div class="col-md-6"><label class="form-label" for="antenne">Antenne souhaitée</label><select class="form-select" id="antenne" name="antenne" required><?php foreach ($antennes as $a): ?><option value="<?= e($a['uuid']) ?>"<?= $o('antenne') === $a['uuid'] ? ' selected' : '' ?>><?= e($a['name']) ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <?php if ($kind === 'PREINSCRIPTION'): ?>
  <div class="col-md-3"><label class="form-label" for="child_first_name">Prénom de l'enfant</label><input class="form-control" id="child_first_name" name="child_first_name" maxlength="60" value="<?= e($o('child_first_name')) ?>" required></div>
  <div class="col-md-3"><label class="form-label" for="child_birth_year">Année de naissance</label><input class="form-control" id="child_birth_year" name="child_birth_year" type="number" min="<?= (int) gmdate('Y') - 25 ?>" max="<?= (int) gmdate('Y') ?>" value="<?= e($o('child_birth_year')) ?>" required></div>
  <div class="col-md-6"><label class="form-label" for="need">Besoin principal</label><select class="form-select" id="need" name="need" required><?php foreach ($needs as $k => $l): ?><option value="<?= e($k) ?>"<?= $o('need') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <?php elseif ($kind === 'RDV'): ?>
  <div class="col-md-4"><label class="form-label" for="purpose">Objet</label><select class="form-select" id="purpose" name="purpose" required><?php foreach ($purposes as $k => $l): ?><option value="<?= e($k) ?>"<?= $o('purpose') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="period">Moment de la journée</label><select class="form-select" id="period" name="period" required><?php foreach ($periods as $k => $l): ?><option value="<?= e($k) ?>"<?= $o('period') === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label" for="wished_date">Date souhaitée (facultatif)</label><input class="form-control" id="wished_date" name="wished_date" type="date" value="<?= e($o('wished_date')) ?>"></div>
  <?php endif; ?>
  <div class="col-12"><label class="form-label" for="message"><?= $kind === 'CONTACT' ? 'Votre message' : 'Précisions (facultatif)' ?></label><textarea class="form-control" id="message" name="message" rows="5" maxlength="<?= $kind === 'CONTACT' ? 1500 : 1000 ?>"<?= $kind === 'CONTACT' ? ' required' : '' ?>><?= e($o('message')) ?></textarea></div>
  <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="consent" name="consent" value="1" required><label class="form-check-label" for="consent">J'accepte que l'établissement conserve ces informations et me recontacte à leur sujet.</label></div></div>
  <div class="col-12"><button class="btn btn-primary btn-pill" type="submit">Envoyer</button></div>
</form>
<?php if ($kind === 'CONTACT') { require __DIR__ . '/_map.php'; } ?>
</div>
