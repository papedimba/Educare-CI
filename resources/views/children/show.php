<?php
$canGuardians = $v->can('children.guardians.view');
$canGUpdate = $v->can('children.guardians.update');
$dt = static fn (?string $s): string => $s === null || $s === '' ? '—' : e(strlen($s) === 10 ? fr_day($s) : fr_dt($s));
?>
<div class="d-flex flex-wrap gap-2 mb-3 no-print">
  <a class="btn btn-link ps-0" href="/children">← Enfants</a>
  <button class="btn btn-outline-secondary ms-auto" type="button" data-print>Imprimer la fiche</button>
  <?php if ($v->can('children.update')): ?><a class="btn btn-outline-secondary" href="/children/<?= e($ch['uuid']) ?>/edit">Modifier l'identité</a><?php endif; ?>
</div>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Cellule d'Éducation et de Suivi Psychologique<br>Fiche enfant — <?= e($antenne['name'] ?? '') ?></div></div>
<div class="row g-3">
  <div class="col-lg-8"><div class="card"><div class="card-body">
    <div class="d-flex gap-3 align-items-start">
      <?php if ($v->can('children.documents.view') && !empty($ch['photo_document_id'])): ?>
        <img class="rounded child-photo" src="/children/<?= e($ch['uuid']) ?>/photo" alt="Photographie de l'enfant" width="96" height="96">
      <?php endif; ?>
      <dl class="row mb-0 flex-grow-1">
        <dt class="col-sm-4">Matricule</dt><dd class="col-sm-8"><?= e($ch['matricule']) ?></dd>
        <dt class="col-sm-4">Nom</dt><dd class="col-sm-8"><?= e($ch['last_name'] . ' ' . $ch['first_name']) ?></dd>
        <dt class="col-sm-4">Naissance</dt><dd class="col-sm-8"><?= e(fr_day($ch['birth_date'])) ?> (<?= e($age) ?> ans)<?= $ch['birth_place'] ? ' — ' . e($ch['birth_place']) : '' ?></dd>
        <dt class="col-sm-4">Sexe</dt><dd class="col-sm-8"><?= $ch['sex'] === 'F' ? 'Féminin' : 'Masculin' ?></dd>
        <dt class="col-sm-4">Nationalité / langues</dt><dd class="col-sm-8"><?= e(trim(($ch['nationality'] ?? '') . ' / ' . ($ch['languages'] ?? ''), ' /') ?: '—') ?></dd>
        <dt class="col-sm-4">Adresse</dt><dd class="col-sm-8"><?= e($ch['address'] ?? '—') ?></dd>
        <dt class="col-sm-4">Antenne</dt><dd class="col-sm-8"><?= e($antenne['name'] ?? '—') ?></dd>
        <dt class="col-sm-4">Statut</dt><dd class="col-sm-8"><span class="badge text-bg-primary"><?= e($statuses[$ch['status']] ?? $ch['status']) ?></span></dd>
      </dl>
    </div>
  </div></div></div>

  <?php if ($v->can('children.admit')): ?>
  <div class="col-lg-4 no-print"><div class="card"><div class="card-body">
    <h2 class="h6">Parcours d'admission</h2>
    <?php if ($transitions === []): ?><p class="text-muted small mb-2">Aucune transition manuelle possible.</p><?php endif; ?>
    <?php if ($transitions !== []): ?>
    <form method="post" action="/children/<?= e($ch['uuid']) ?>/status" class="mb-3"><?= $v->csrfField() ?>
      <label class="form-label small" for="to">Nouveau statut</label>
      <select class="form-select form-select-sm mb-2" id="to" name="to"><?php foreach ($transitions as $t): ?><option value="<?= e($t) ?>"><?= e($statuses[$t] ?? $t) ?></option><?php endforeach; ?></select>
      <label class="form-label small" for="reason">Motif (obligatoire pour refus, sortie, attente, retour)</label>
      <input class="form-control form-control-sm mb-2" id="reason" name="reason" maxlength="500">
      <button class="btn btn-sm btn-ec" type="submit">Changer le statut</button>
    </form>
    <?php endif; ?>
    <?php if (in_array($ch['status'], ['ADMIS', 'INSCRIT', 'SORTI'], true)): ?>
    <form method="post" action="/children/<?= e($ch['uuid']) ?>/enroll"><?= $v->csrfField() ?>
      <label class="form-label small" for="school_year">(Ré)inscrire pour l'année</label>
      <select class="form-select form-select-sm mb-2" id="school_year" name="school_year" required>
        <option value="">—</option><?php foreach ($years as $y): ?><option value="<?= e($y['uuid']) ?>"<?= $y['is_current'] ? ' selected' : '' ?>><?= e($y['label']) ?></option><?php endforeach; ?>
      </select>
      <label class="form-label small" for="group">Classe / groupe</label>
      <select class="form-select form-select-sm mb-2" id="group" name="group"><option value="">—</option>
        <?php foreach ($groups as $g): ?><option value="<?= e($g['uuid']) ?>"><?= e($g['label'] . ' — ' . $g['name']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-ec" type="submit">Inscrire</button>
    </form>
    <?php endif; ?>
  </div></div></div>
  <?php endif; ?>

  <div class="col-12"><div class="card"><div class="card-body">
    <h2 class="h6">Inscriptions</h2>
    <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Année</th><th>Type</th><th>Antenne</th><th>Classe</th><th>Statut</th></tr></thead><tbody>
    <?php foreach ($enrollments as $e): ?><tr><td><?= e($e['year_label']) ?></td><td><?= e($e['kind'] === 'INSCRIPTION' ? 'Inscription' : 'Réinscription') ?></td><td><?= e($e['antenne_name']) ?></td><td><?= e($e['group_name'] ?? '—') ?></td><td><?= e($e['status']) ?></td></tr><?php endforeach; ?>
    <?php if ($enrollments === []): ?><tr><td colspan="5" class="text-muted">Aucune inscription.</td></tr><?php endif; ?>
    </tbody></table></div>
  </div></div></div>

  <?php if ($canGuardians): ?>
  <div class="col-12"><div class="card"><div class="card-body">
    <h2 class="h6">Responsables légaux</h2>
    <?php foreach ($guardians as $g): ?>
      <div class="border rounded p-2 mb-2<?= $g['valid_to'] !== null ? ' opacity-50' : '' ?>">
        <div class="d-flex flex-wrap gap-2 align-items-center">
          <strong><?= e($g['last_name'] . ' ' . $g['first_name']) ?></strong>
          <span class="badge text-bg-light"><?= e($relationships[$g['relationship']] ?? $g['relationship']) ?></span>
          <?php if ($g['is_primary']): ?><span class="badge text-bg-primary">Principal</span><?php endif; ?>
          <?php if ($g['has_parental_authority']): ?><span class="badge text-bg-secondary">Autorité parentale</span><?php endif; ?>
          <?php if ($g['is_financial_responsible']): ?><span class="badge text-bg-secondary">Financier</span><?php endif; ?>
          <?php if ($g['valid_to'] !== null): ?><span class="badge text-bg-dark">Clos le <?= $dt($g['valid_to']) ?></span><?php endif; ?>
        </div>
        <div class="small text-muted">Tél. <?= e($g['phone']) ?><?= $g['email'] ? ' · ' . e($g['email']) : '' ?> · Pièce : <?= e($g['id_masked'] ?? '—') ?></div>
        <?php if ($g['restriction_note']): ?><div class="small text-danger">Restriction : <?= e($g['restriction_note']) ?></div><?php endif; ?>
        <?php if ($canGUpdate && $g['valid_to'] === null): ?>
        <div class="d-flex flex-wrap gap-2 mt-2 no-print">
          <a class="btn btn-sm btn-outline-secondary no-print" href="/children/<?= e($ch['uuid']) ?>/guardians/<?= e($g['uuid']) ?>">Modifier / droits</a>
          <?php if ($v->can('portal.invite') && empty($g['user_id']) && !empty($g['email'])): ?>
          <form method="post" action="/children/<?= e($ch['uuid']) ?>/guardians/<?= e($g['uuid']) ?>/invite" class="m-0 no-print" data-confirm="Envoyer une invitation au portail à cette adresse e-mail ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-primary" type="submit">Inviter au portail</button></form>
          <?php elseif (!empty($g['user_id'])): ?><span class="badge text-bg-success align-self-center">Compte portail actif</span><?php endif; ?>
          <form method="post" action="/children/<?= e($ch['uuid']) ?>/guardians/<?= e($g['uuid']) ?>/end" class="d-flex gap-2 no-print" data-confirm="Clore ce lien ?"><?= $v->csrfField() ?>
            <input class="form-control form-control-sm" name="reason" placeholder="Motif de clôture" required maxlength="255" aria-label="Motif de clôture"><button class="btn btn-sm btn-outline-danger" type="submit">Clore</button></form>
        </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if ($guardians === []): ?><p class="text-muted small">Aucun responsable enregistré.</p><?php endif; ?>
    <?php if ($canGUpdate): ?>
    <details class="no-print"><summary class="btn btn-sm btn-outline-secondary">Ajouter un responsable</summary>
      <form method="post" action="/children/<?= e($ch['uuid']) ?>/guardians" class="row g-2 mt-2"><?= $v->csrfField() ?>
        <div class="col-md-4"><input class="form-control" name="last_name" placeholder="Nom" required maxlength="100" aria-label="Nom"></div>
        <div class="col-md-4"><input class="form-control" name="first_name" placeholder="Prénoms" required maxlength="100" aria-label="Prénoms"></div>
        <div class="col-md-4"><input class="form-control" name="phone" placeholder="Téléphone" required maxlength="25" aria-label="Téléphone"></div>
        <div class="col-md-4"><input class="form-control" type="email" name="email" placeholder="E-mail" maxlength="190" aria-label="E-mail"></div>
        <div class="col-md-4"><input class="form-control" name="id_document_no" placeholder="N° pièce d'identité" maxlength="60" autocomplete="off" aria-label="Pièce d'identité"></div>
        <div class="col-md-4"><select class="form-select" name="relationship" aria-label="Lien" required><?php foreach ($relationships as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-12">
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="n_auth" name="has_parental_authority" value="1"><label class="form-check-label" for="n_auth">Autorité parentale</label></div>
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="n_prim" name="is_primary" value="1"><label class="form-check-label" for="n_prim">Principal</label></div>
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="n_fin" name="is_financial_responsible" value="1"><label class="form-check-label" for="n_fin">Financier</label></div>
        </div>
        <div class="col-12"><button class="btn btn-sm btn-ec" type="submit">Ajouter</button></div>
      </form>
    </details>
    <?php if ($linkable !== []): ?>
    <details class="mt-2 no-print"><summary class="btn btn-sm btn-outline-secondary">Lier un responsable existant (fratrie)</summary>
      <form method="post" action="/children/<?= e($ch['uuid']) ?>/guardians/link" class="row g-2 mt-2"><?= $v->csrfField() ?>
        <div class="col-md-6"><select class="form-select" name="guardian" required aria-label="Responsable"><?php foreach ($linkable as $l): ?><option value="<?= e($l['uuid']) ?>"><?= e($l['last_name'] . ' ' . $l['first_name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-4"><select class="form-select" name="relationship" aria-label="Lien" required><?php foreach ($relationships as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-2"><button class="btn btn-ec" type="submit">Lier</button></div>
        <div class="col-12">
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="l_auth" name="has_parental_authority" value="1"><label class="form-check-label" for="l_auth">Autorité parentale</label></div>
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="l_prim" name="is_primary" value="1"><label class="form-check-label" for="l_prim">Principal</label></div>
          <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" id="l_fin" name="is_financial_responsible" value="1"><label class="form-check-label" for="l_fin">Financier</label></div>
          <div class="form-text">L'autorité parentale ouvre au parent les comptes rendus, documents et bulletins de cet enfant : ne la cochez que s'il l'a réellement.</div>
        </div>
      </form>
    </details>
    <?php endif; endif; ?>
  </div></div></div>

  <div class="col-12"><div class="card"><div class="card-body">
    <h2 class="h6">Contacts d'urgence</h2>
    <ul class="list-group mb-2">
      <?php foreach ($contacts as $c): ?>
        <li class="list-group-item d-flex flex-wrap gap-2 align-items-center"><span><?= e($c['name']) ?> — <?= e($c['phone']) ?><?= $c['relationship'] ? ' (' . e($c['relationship']) . ')' : '' ?><?= $c['authorized_pickup'] ? ' · autorisé à récupérer l\'enfant' : '' ?></span>
          <?php if ($canGUpdate): ?><form method="post" action="/children/<?= e($ch['uuid']) ?>/contacts/<?= e($c['uuid']) ?>/delete" class="ms-auto no-print" data-confirm="Supprimer ce contact ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button></form><?php endif; ?></li>
      <?php endforeach; ?>
      <?php if ($contacts === []): ?><li class="list-group-item text-muted">Aucun contact.</li><?php endif; ?>
    </ul>
    <?php if ($canGUpdate): ?>
    <form method="post" action="/children/<?= e($ch['uuid']) ?>/contacts" class="row g-2 no-print"><?= $v->csrfField() ?>
      <div class="col-md-3"><input class="form-control" name="name" placeholder="Nom" required maxlength="150" aria-label="Nom du contact"></div>
      <div class="col-md-3"><input class="form-control" name="phone" placeholder="Téléphone" required maxlength="25" aria-label="Téléphone du contact"></div>
      <div class="col-md-3"><input class="form-control" name="relationship" placeholder="Lien" maxlength="60" aria-label="Lien"></div>
      <div class="col-md-3 d-flex gap-2 align-items-center"><div class="form-check"><input class="form-check-input" type="checkbox" id="pickup" name="authorized_pickup" value="1"><label class="form-check-label" for="pickup">Récupération</label></div><button class="btn btn-ec" type="submit">Ajouter</button></div>
    </form>
    <?php endif; ?>
  </div></div></div>
  <?php endif; ?>

  <?php if ($v->can('children.documents.view')): ?>
  <div class="col-12"><div class="card"><div class="card-body">
    <h2 class="h6">Documents (chiffrés au repos, accès journalisé)</h2>
    <ul class="list-group mb-2">
      <?php foreach ($documents as $d): ?>
        <li class="list-group-item d-flex flex-wrap gap-2 align-items-center">
          <a href="/children/<?= e($ch['uuid']) ?>/documents/<?= e($d['uuid']) ?>"><?= e($d['title']) ?></a>
          <span class="badge text-bg-light"><?= e($categories[$d['category']] ?? $d['category']) ?></span>
          <span class="small text-muted"><?= e($d['original_name']) ?> · <?= e((string) round($d['size_bytes'] / 1024)) ?> Ko · <?= $dt($d['created_at']) ?></span>
          <?php if ($v->can('children.documents.delete')): ?><form method="post" action="/children/<?= e($ch['uuid']) ?>/documents/<?= e($d['uuid']) ?>/delete" class="ms-auto no-print" data-confirm="Supprimer ce document ?"><?= $v->csrfField() ?><button class="btn btn-sm btn-outline-danger" type="submit">Supprimer</button></form><?php endif; ?>
        </li>
      <?php endforeach; ?>
      <?php if ($documents === []): ?><li class="list-group-item text-muted">Aucun document.</li><?php endif; ?>
    </ul>
    <?php if ($v->can('children.documents.create')): ?>
    <form method="post" action="/children/<?= e($ch['uuid']) ?>/documents" enctype="multipart/form-data" class="row g-2 no-print"><?= $v->csrfField() ?>
      <div class="col-md-3"><select class="form-select" name="category" aria-label="Catégorie" required><?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><input class="form-control" name="title" placeholder="Titre" required maxlength="190" aria-label="Titre"></div>
      <div class="col-md-3"><input class="form-control" type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required aria-label="Fichier"></div>
      <div class="col-md-2"><input class="form-control" type="date" name="valid_until" aria-label="Valide jusqu'au"></div>
      <div class="col-md-1"><button class="btn btn-ec" type="submit">Envoyer</button></div>
      <div class="form-text">PDF, JPG ou PNG, 5 Mo maximum.</div>
    </form>
    <?php endif; ?>
  </div></div></div>
  <?php endif; ?>

  <?php if ($destinations !== [] && !in_array($ch['status'], ['ARCHIVE'], true)): ?>
  <div class="col-12 no-print"><div class="card"><div class="card-body">
    <h2 class="h6">Demander un transfert vers une autre antenne</h2>
    <form method="post" action="/children/<?= e($ch['uuid']) ?>/transfer" class="row g-2"><?= $v->csrfField() ?>
      <div class="col-md-4"><select class="form-select" name="to_antenne" required aria-label="Antenne d'accueil"><option value="">— Antenne d'accueil —</option><?php foreach ($destinations as $d): ?><option value="<?= e($d['uuid']) ?>"><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><input class="form-control" name="reason" placeholder="Motif" required maxlength="500" aria-label="Motif"></div>
      <div class="col-md-2"><button class="btn btn-ec" type="submit">Demander</button></div>
    </form>
  </div></div></div>
  <?php endif; ?>

  <div class="col-lg-6"><div class="card"><div class="card-body">
    <h2 class="h6">Historique des statuts</h2>
    <ul class="list-unstyled small mb-0">
      <?php foreach ($history as $h): ?><li><?= $dt($h['decided_at']) ?> — <?= e($h['from_status'] ? ($statuses[$h['from_status']] ?? $h['from_status']) . ' → ' : '') ?><strong><?= e($statuses[$h['to_status']] ?? $h['to_status']) ?></strong><?= $h['reason'] ? ' · ' . e($h['reason']) : '' ?> <span class="text-muted">(<?= e($h['display_name'] ?? 'système') ?>)</span></li><?php endforeach; ?>
    </ul>
  </div></div></div>
  <div class="col-lg-6"><div class="card"><div class="card-body">
    <h2 class="h6">Historique des transferts</h2>
    <ul class="list-unstyled small mb-0">
      <?php foreach ($transfers as $t): ?><li><?= $dt($t['requested_at']) ?> — <?= e($t['from_name']) ?> → <?= e($t['to_name']) ?> · <strong><?= e($t['status']) ?></strong> · <?= e($t['reason']) ?></li><?php endforeach; ?>
      <?php if ($transfers === []): ?><li class="text-muted">Aucun transfert.</li><?php endif; ?>
    </ul>
  </div></div></div>
</div>
<p class="print-only small"><strong>Document confidentiel</strong> — données personnelles d'un enfant, à ne pas diffuser. Édité le <?= e(fr_dt(gmdate('Y-m-d H:i:s'))) ?>.</p>
