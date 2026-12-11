<?php

/*
| Module « Emplois du temps ». Toutes ces valeurs sont PROVISOIRES : horaires,
| durée des séances et volumes horaires sont à valider avec l'école.
*/
return [
    // Jours de classe (ISO : 1 = lundi … 6 = samedi).
    'days' => [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi'],

    /*
    | Jours facultatifs : ouverts à la saisie mais vides par défaut (le samedi
    | matin, selon les besoins). Masqués chez l'enseignant et le parent tant
    | qu'aucun cours n'y est placé ; ignorés par le jeu de démonstration.
    */
    'optional_days' => [6],

    /*
    | Créneaux d'une heure. « half » regroupe les créneaux d'une même demi-journée :
    | une séance de 2 heures doit tenir dans une demi-journée (la récréation peut
    | être à cheval). Les numéros servent de clé en base : ne pas les renuméroter
    | une fois des emplois du temps saisis.
    */
    'periods' => [
        1 => ['start' => '08:00', 'end' => '09:00', 'half' => 'matin'],
        2 => ['start' => '09:00', 'end' => '10:00', 'half' => 'matin'],
        3 => ['start' => '10:15', 'end' => '11:15', 'half' => 'matin'],
        4 => ['start' => '11:15', 'end' => '12:15', 'half' => 'matin'],
        5 => ['start' => '15:00', 'end' => '16:00', 'half' => 'apres-midi'],
        6 => ['start' => '16:00', 'end' => '17:00', 'half' => 'apres-midi'],
    ],

    // Pauses affichées dans la grille, après le créneau indiqué.
    'breaks' => [
        2 => 'Récréation · 10 h – 10 h 15',
        4 => 'Pause déjeuner · 12 h 15 – 15 h',
    ],

    // Créneaux sans cours : mercredi et samedi après-midi.
    'closed' => [3 => [5, 6], 6 => [5, 6]],

    // Durée maximale d'une séance, en créneaux.
    'max_duration' => 2,

    /*
    | Volume horaire hebdomadaire par matière (heures), mêmes clés que
    | config/notes.php. Sert à afficher les heures « à placer ».
    */
    'weekly_hours' => [
        'elementaire' => [
            'Français' => 9, 'Mathématiques' => 7, 'Sciences d\'observation' => 3,
            'Histoire-Géographie' => 3, 'Éducation civique' => 2,
        ],
        'college' => [
            'Français' => 5, 'Mathématiques' => 5, 'Anglais' => 3, 'Histoire-Géographie' => 3,
            'Sciences de la vie et de la terre' => 2, 'Sciences physiques' => 2, 'Éducation physique' => 2,
        ],
        'lycee_s' => [
            'Mathématiques' => 6, 'Sciences physiques' => 5, 'Sciences de la vie et de la terre' => 4,
            'Français' => 3, 'Anglais' => 3, 'Histoire-Géographie' => 2, 'Éducation physique' => 2,
        ],
        'lycee_l' => [
            'Français' => 6, 'Histoire-Géographie' => 5, 'Anglais' => 4, 'Espagnol' => 4,
            'Mathématiques' => 2, 'Éducation physique' => 2,
        ],
    ],
];
