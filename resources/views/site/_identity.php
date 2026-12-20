<?php
// Coordonnées et chiffres affichés par le site public. TEXTES PROVISOIRES repris des maquettes : à remplacer par les valeurs réelles
// avant d'activer le site (docs/open-questions.md Q32, docs/go-no-go.md n° 18).
return [
    'address' => "Abidjan, Côte d'Ivoire",
    'phone' => '+225 27 22 34 56 78',
    'email' => 'contact@cespsy.ci',
    'figures' => [
        ['users', '300+', 'Enfants accompagnés'],
        ['user', '50+', 'Professionnels spécialisés'],
        ['building', 'Plusieurs', 'départements'],
        ['globe', 'Multi-antennes', 'en développement'],
    ],
    'strip' => [
        ['graduation', 'Éducation adaptée et inclusive', ''],
        ['heart', 'Suivi psychologique', 'orange'],
        ['chat', 'Orthophonie', ''],
        ['activity', 'Psychomotricité', 'orange'],
        ['hand', 'Ergothérapie', ''],
        ['users', 'Accompagnement des familles', 'orange'],
    ],
    // [icône, libellé, photo (public/assets/img/site/<nom>.jpg), description pour l'accessibilité]
    'services' => [
        ['book', 'Scolarisation adaptée', 'scolarisation'], ['puzzle', 'Interventions thérapeutiques', 'therapie'], ['users', 'Suivi psychologique', 'accompagnement'],
        ['bed', 'Internat et vie quotidienne', 'internat'], ['bus', 'Transport des enfants', 'transport'], ['graduation', 'Formation AESH', 'formation-aesh'], ['ball', 'Loisirs et activités inclusives', 'loisirs'],
    ],
    // Vie du centre : [photo, légende]
    'gallery' => [
        ['sensibilisation', 'Journée de sensibilisation à l\'autisme'], ['formation-professionnels', 'Formation des professionnels'], ['accompagnement-individuel', 'Accompagnement individuel'],
    ],
];
