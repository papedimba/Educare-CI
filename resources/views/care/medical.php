<a class="btn btn-link ps-0 no-print" href="/care/children/<?= e($ch['uuid']) ?>">← Dossier</a>
<div class="alert alert-danger">Consultation journalisée avec votre motif. Ne copiez pas ces informations hors du système.</div>
<?php foreach ($rows as $r): $c = $r['content']; ?>
  <div class="card mb-2"><div class="card-body"><div class="small text-muted"><?= e(App\Core\Time::local($r['occurred_at'])) ?> — <?= e($r['author']) ?> — <?= $r['status'] === 'VALIDE' ? 'validé' : 'brouillon' ?></div>
    <h2 class="h6"><?= e($c['title'] ?? '') ?></h2><p class="pre-wrap mb-0"><?= e($c['text'] ?? '') ?></p>
    <?php if ($r['status'] === 'BROUILLON' && (int) $r['author_id'] === $me): ?>
      <form method="post" action="/care/children/<?= e($ch['uuid']) ?>/records/<?= e($r['uuid']) ?>/validate" class="mt-2"><?= $v->csrfField() ?><button class="btn btn-sm btn-ec" type="submit">Valider</button></form><?php endif; ?></div></div>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="text-muted">Aucune donnée médicale enregistrée.</p><?php endif; ?>
