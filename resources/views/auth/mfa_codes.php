<div class="alert alert-success">Vérification en deux étapes activée.</div>
<div class="card"><div class="card-body">
  <p><strong>Conservez ces codes de secours en lieu sûr.</strong> Chacun ne peut servir qu'une fois et ils ne seront plus affichés.</p>
  <ul class="secret-box list-unstyled"><?php foreach ($codes as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>
  <button class="btn btn-outline-secondary no-print" type="button" data-print>Imprimer</button>
  <a class="btn btn-ec no-print" href="/">Continuer</a>
</div></div>
