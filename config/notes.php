<?php

/*
| Module « Notes et bulletins ». Toutes ces valeurs sont PROVISOIRES et
| doivent être validées avec l'école.
*/
return [
    /*
    | Moyenne d'une matière sur le trimestre (usage courant au Sénégal) :
    | (moyenne des devoirs × poids devoirs + composition × poids composition)
    | / (somme des poids présents). Avec 1 et 1 : (moyenne des devoirs + composition) / 2.
    | S'il n'y a que des devoirs, ou seulement la composition, c'est cette note qui compte.
    */
    'weights' => ['devoir' => 1, 'composition' => 1],

    /*
    | Appréciations, par seuil exprimé sur 20 (une moyenne sur 10 est ramenée
    | sur 20 avant comparaison). Du plus haut au plus bas.
    */
    'appreciations' => [
        16 => 'Très bien',
        14 => 'Bien',
        12 => 'Assez bien',
        10 => 'Passable',
        8 => 'Insuffisant',
        0 => 'Très insuffisant',
    ],

    // Distinctions du conseil de classe, seuils sur 20.
    'mentions' => [
        16 => 'Félicitations',
        14 => 'Encouragements',
        12 => 'Tableau d\'honneur',
    ],

    /*
    | Matières et coefficients par défaut (utilisés par le jeu de démonstration).
    | Lycée : séries scientifiques (S) et littéraires (L).
    */
    'subjects' => [
        'elementaire' => [
            'Français' => 1, 'Mathématiques' => 1, 'Sciences d\'observation' => 1,
            'Histoire-Géographie' => 1, 'Éducation civique' => 1,
        ],
        'college' => [
            'Français' => 4, 'Mathématiques' => 4, 'Anglais' => 2, 'Histoire-Géographie' => 2,
            'Sciences de la vie et de la terre' => 2, 'Sciences physiques' => 2, 'Éducation physique' => 1,
        ],
        'lycee_s' => [
            'Mathématiques' => 5, 'Sciences physiques' => 5, 'Sciences de la vie et de la terre' => 4,
            'Français' => 3, 'Anglais' => 2, 'Histoire-Géographie' => 2, 'Éducation physique' => 1,
        ],
        'lycee_l' => [
            'Français' => 5, 'Histoire-Géographie' => 4, 'Anglais' => 4, 'Espagnol' => 3,
            'Mathématiques' => 2, 'Éducation physique' => 1,
        ],
    ],
];
