<ul class="list-group">
<?php foreach ($rows as $d): ?>
<li class="list-group-item d-flex justify-content-between align-items-center">
  <span><?= e($d['title']) ?> <span class="small text-muted">(<?= e($d['original_name']) ?>, <?= e(number_format((int) $d['size_bytes'] / 1024, 0, ',', ' ')) ?> Ko)</span></span>
  <a class="btn btn-sm btn-outline-primary" href="/portal/children/<?= e($link['uuid']) ?>/documents/<?= e($d['uuid']) ?>">Télécharger</a>
</li>
<?php endforeach; ?>
<?php if ($rows === []): ?><li class="list-group-item text-muted">Aucun document partagé.</li><?php endif; ?>
</ul>
<p class="small text-muted mt-2">Chaque téléchargement est journalisé. Le lien est valable quelques minutes.</p>
