<?php /** @var App\Core\View $v */ ?>
<div class="container py-4">
  <h1 class="h2 fw-bold"><?= e($doc['title']) ?></h1>
  <div class="card"><div class="card-body p-4"><div class="pre-wrap"><?= e($doc['body']) ?></div></div></div>
  <div class="mt-3 d-flex flex-wrap gap-2"><a class="btn btn-primary btn-pill" href="/site/formulaires/rendez-vous">Demander un rendez-vous</a><a class="btn btn-outline-primary btn-pill" href="/site/formulaires/contact">Nous contacter</a></div>
</div>
