<?php
/** Cloche : fenêtre des dernières notifications (menu Bootstrap). Sans JavaScript, le lien ouvre la page complète. @var App\Core\View $v */
?>
<div class="dropdown bell">
  <a class="btn btn-icon position-relative" href="/notifications" role="button" data-bs-toggle="dropdown" data-bs-display="static" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifications<?= $v->unread > 0 ? ' (' . (int) $v->unread . ' non lues)' : '' ?>"><?= icon('bell', $size) ?><?php if ($v->unread > 0): ?><span class="badge-dot"><?= (int) $v->unread ?></span><?php endif; ?></a>
  <div class="dropdown-menu dropdown-menu-end bell-panel">
    <div class="bell-head"><strong>Notifications</strong>
      <?php if ($v->unread > 0): ?><form method="post" action="/notifications/read"><?= $v->csrfField() ?><button class="btn btn-link btn-sm p-0" type="submit">Tout marquer comme lu</button></form><?php endif; ?></div>
    <ul class="bell-list">
    <?php foreach ($v->recent as $n): ?>
      <li class="bell-item<?= $n['read_at'] === null ? ' is-unread' : '' ?>"><a href="<?= e($n['link'] ?: '/notifications') ?>"><span class="bell-subject"><?= e($n['subject']) ?></span><span class="bell-body"><?= e($n['body']) ?></span><span class="bell-date"><?= e(fr_dt($n['created_at'])) ?></span></a></li>
    <?php endforeach; ?>
    <?php if ($v->recent === []): ?><li class="bell-empty">Aucune notification.</li><?php endif; ?>
    </ul>
    <a class="bell-all" href="/notifications">Voir toutes les notifications</a>
  </div>
</div>
