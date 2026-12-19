<?php if ($pages > 1): ?>
<nav class="mt-3 no-print" aria-label="Pagination"><ul class="pagination pagination-sm flex-wrap">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <li class="page-item<?= $i === $page ? ' active' : '' ?>"><a class="page-link" href="?<?= e(http_build_query($query + ['page' => $i])) ?>"><?= $i ?></a></li>
  <?php endfor; ?>
</ul></nav>
<?php endif; ?>
