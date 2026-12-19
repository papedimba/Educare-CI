<a class="btn btn-link ps-0 no-print" href="/care/children/<?= e($ch['uuid']) ?>">← Dossier</a>
<p class="text-muted"><?= e($ch['matricule'] . ' — ' . $ch['last_name'] . ' ' . $ch['first_name']) ?></p>
<ul class="list-group">
<?php foreach ($events as $ev): ?>
  <li class="list-group-item d-flex flex-wrap gap-2 align-items-center"><span class="text-muted small text-nowrap"><?= e(App\Core\Time::local($ev['at'])) ?></span>
    <span class="badge text-bg-light"><?= e($ev['label']) ?></span><span><?= e($ev['detail']) ?></span>
    <?php if ($ev['link']): ?><a class="btn btn-sm btn-outline-secondary ms-auto no-print" href="<?= e($ev['link']) ?>">Ouvrir</a><?php endif; ?></li>
<?php endforeach; ?>
<?php if ($events === []): ?><li class="list-group-item text-muted">Aucun événement visible pour vous.</li><?php endif; ?>
</ul>
<p class="small text-muted mt-2">Les données médicales et les notes privées d'autrui n'apparaissent jamais dans cette chronologie.</p>
