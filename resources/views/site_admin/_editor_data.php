<?php
/**
 * Données de l'éditeur visuel : liens internes possibles et images téléversées.
 * @var array<string,string> $pages slug => libellé  @var list<array<string,mixed>> $media
 */
$edLinks = [['label' => 'Accueil', 'href' => '/site'], ['label' => 'Actualités', 'href' => '/site/actualites'], ['label' => 'Antennes', 'href' => '/site/antennes'],
    ['label' => 'Formulaire de contact', 'href' => '/site/formulaires/contact'], ['label' => 'Préinscription', 'href' => '/site/formulaires/preinscription'], ['label' => 'Demande de rendez-vous', 'href' => '/site/formulaires/rendez-vous']];
foreach ($pages as $edSlug => $edLabel) {
    if ($edSlug !== 'accueil') {
        $edLinks[] = ['label' => 'Page : ' . $edLabel, 'href' => '/site/pages/' . $edSlug];
    }
}
$edMedia = array_map(static fn (array $m): array => ['uuid' => (string) $m['uuid'], 'title' => (string) $m['title']], $media);
?>
<div id="editor-data" hidden data-links="<?= e(json_encode($edLinks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>" data-media="<?= e(json_encode($edMedia, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"></div>
<script src="<?= e(asset('/assets/js/editor.js')) ?>"></script>
