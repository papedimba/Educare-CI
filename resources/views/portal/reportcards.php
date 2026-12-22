<?php if ($rows !== []): ?><div class="d-flex justify-content-end mb-2 no-print"><button class="btn btn-sm btn-outline-secondary" type="button" data-print>Imprimer</button></div>
<div class="print-only print-head"><img src="/assets/img/logo.jpg" width="64" height="64" alt=""><div><strong>CESPSY</strong><br>Bulletins de <?= e($link['first_name'] . ' ' . $link['last_name']) ?></div></div><?php endif; ?>
<?php foreach ($rows as $b): ?>
<div class="card mb-3"><div class="card-body">
  <h2 class="h6"><?= e($b['year_label']) ?> — <?= e($b['period_label']) ?></h2>
  <div class="small text-muted mb-2">Publié le <?= e(fr_dt($b['published_at'])) ?></div>
  <?php if ($b['grades'] !== []): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-2"><thead><tr><th>Matière</th><th class="text-end">Note /20</th><th>Commentaire</th></tr></thead><tbody>
    <?php foreach ($b['grades'] as $g): ?><tr><td><?= e($g['subject']) ?></td><td class="text-end"><?= e($g['score'] === '' ? '—' : $g['score']) ?></td><td><?= e($g['comment']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($b['average'] !== ''): ?><p class="mb-2"><strong>Moyenne : <?= e($b['average']) ?> / 20</strong> <span class="small text-muted">(sans coefficient)</span></p><?php endif; ?>
  <?php endif; ?>
  <?php if ($b['appreciation'] !== ''): ?><h3 class="h6 mt-2 mb-1">Appréciation générale</h3><div class="pre-wrap"><?= e($b['appreciation']) ?></div><?php endif; ?>
</div></div>
<?php endforeach; ?>
<?php if ($rows === []): ?><p class="text-muted">Aucun bulletin publié.</p><?php endif; ?>
