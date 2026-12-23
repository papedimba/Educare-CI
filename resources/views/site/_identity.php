<?php
// Coordonnées et chiffres affichés par le site public. TEXTES PROVISOIRES repris des maquettes : à remplacer par les valeurs réelles
// avant d'activer le site (docs/open-questions.md Q32, docs/go-no-go.md n° 18).
return [
    'address' => "Abidjan, Côte d'Ivoire",
    'phone' => '+225 27 22 34 56 78',
    'email' => 'contact@cespsy.ci',
    // Section « À propos » de l'accueil et titre de la bande des chiffres (modifiables dans les réglages du site)
    'about' => [
        'title' => 'À propos du CESPSY',
        'photo' => 'batiment',
        'mission' => [['Notre mission', 'Accompagner, éduquer et inclure'], ['Notre vision', 'Un avenir plus autonome et inclusif pour chaque enfant'], ['Nos valeurs', 'Bienveillance · Professionnalisme · Inclusion · Éthique · Collaboration']],
    ],
    // Première diapositive de l'accueil (modifiable dans les réglages ; les deux derniers mots du titre sont en orange)
    'hero' => [
        'title' => 'Accompagner chaque enfant vers son plein potentiel',
        'lead' => 'Un centre spécialisé dans l\'éducation, le suivi psychologique, thérapeutique et l\'inclusion des enfants présentant des troubles du neurodéveloppement, notamment l\'autisme.',
        'photo' => 'accompagnement-individuel',
        'btn1_label' => 'Découvrir nos services', 'btn1_link' => '/site/pages/programmes',
        'btn2_label' => 'Demander un rendez-vous', 'btn2_link' => '/site/formulaires/rendez-vous',
        'quote' => 'Vous n\'êtes pas seuls.',
    ],
    'figures_title' => ['Le CESPSY', 'en quelques chiffres'],
    // Coordonnées GPS « latitude, longitude » de la carte de contact : vide = pas de carte (aucune position inventée)
    'gps' => '',
    'figures' => [
        ['users', '300+', 'Enfants accompagnés'],
        ['user', '50+', 'Professionnels spécialisés'],
        ['building', 'Plusieurs', 'départements'],
        ['globe', 'Multi-antennes', 'en développement'],
    ],
    'strip' => [
        ['graduation', 'Éducation adaptée et inclusive', '', 'scolarisation-adaptee'],
        ['heart', 'Suivi psychologique', 'orange', 'suivi-psychologique'],
        ['chat', 'Orthophonie', '', 'orthophonie'],
        ['activity', 'Psychomotricité', 'orange', 'psychomotricite'],
        ['hand', 'Ergothérapie', '', 'ergotherapie'],
        ['users', 'Accompagnement des familles', 'orange', 'accompagnement-des-familles'],
    ],
    // [icône, libellé, photo (public/assets/img/site/<nom>.jpg), description pour l'accessibilité]
    'services' => [
        ['book', 'Scolarisation adaptée', 'scolarisation'], ['puzzle', 'Interventions thérapeutiques', 'therapie'], ['users', 'Suivi psychologique', 'accompagnement'],
        ['bed', 'Internat et vie quotidienne', 'internat'], ['bus', 'Transport des enfants', 'transport'], ['graduation', 'Formation AESH', 'formation-professionnels'], ['ball', 'Loisirs et activités inclusives', 'loisirs'],
    ],
    // Vie du centre : [photo, légende]
    'gallery' => [
        ['formation-aesh', 'Lancement de la formation AESH'], ['sensibilisation', 'Journée de sensibilisation à l\'autisme'], ['communaute', 'Nos enfants ont du talent'],
    ],
    // Bandeau des pages intérieures : clé => [photo, description pour l'accessibilité, phrase d'introduction]
    'banners' => [
        'presentation' => ['batiment', 'Façade du centre CESPSY', 'Un centre dédié aux enfants présentant des troubles du neurodéveloppement et à leurs familles.'],
        'programmes' => ['therapie', 'Une professionnelle et un enfant jouent avec un puzzle de lettres et de formes', 'Éducation, suivi psychologique, thérapies et activités.'],
        'admission' => ['accompagnement-individuel', 'Une professionnelle et un enfant construisent ensemble avec des briques de couleur', 'Les étapes pour inscrire votre enfant.'],
        'contact' => ['accompagnement', 'Une professionnelle écoute un enfant qui dessine, dans un salon calme', 'Une question ? Écrivez-nous ou prenez rendez-vous.'],
        'actualites' => ['communaute', 'Enfants, familles et professionnels réunis autour d\'une activité musicale et de dessins', 'La vie du centre, ses événements et ses annonces.'],
        'antennes' => ['batiment', 'Façade du centre CESPSY', 'Où nous trouver.'],
        'preinscription' => ['scolarisation', 'Un enfant écrit dans son cahier à son pupitre', 'Remplissez ce formulaire : l\'équipe vous recontactera.'],
        'rendez-vous' => ['accompagnement-individuel', 'Une professionnelle et un enfant construisent ensemble avec des briques de couleur', 'Choisissez une antenne et un moment qui vous convient.'],
        'contact-form' => ['accompagnement', 'Une professionnelle écoute un enfant qui dessine, dans un salon calme', 'Nous vous répondons dès que possible.'],
        'merci' => ['communaute', 'Enfants, familles et professionnels réunis autour d\'une activité musicale et de dessins', 'Votre demande a bien été reçue.'],
    ],
];
