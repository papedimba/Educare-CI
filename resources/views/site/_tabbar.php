<?php
/** Barre d'onglets du bas (mobile). Entrées fixes ; une page n'y figure que si elle est publiée et dans le menu. @var list<array<string,mixed>> $menu */
$known = ['/site' => true, '/site/formulaires/contact' => true];
foreach (($menu ?? []) as $m) {
    $known[(string) $m['url']] = true;
    foreach ($m['children'] as $c) {
        $known[(string) $c['url']] = true;
    }
}
$tabs = [['/site', 'home', 'Accueil'], ['/site/pages/programmes', 'grid', 'Services'], ['/site/actualites', 'calendar', 'Actualités'], ['/site/pages/admission', 'clipboard', 'Admission'], ['/site/formulaires/contact', 'mail', 'Contact']];
$here = $v->currentPath;
?>
<nav class="site-tabbar d-lg-none" aria-label="Navigation rapide">
<?php foreach ($tabs as [$url, $ico, $label]): if (!isset($known[$url])) { continue; } $on = $url === '/site' ? $here === '/site' : str_starts_with($here, $url); ?>
  <a class="tab<?= $on ? ' active' : '' ?>" href="<?= e($url) ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= icon($ico, 22) ?><span><?= e($label) ?></span></a>
<?php endforeach; ?>
</nav>
