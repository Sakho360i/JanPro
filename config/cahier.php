<?php

/*
| Module « Cahier de textes ». Valeurs PROVISOIRES, à valider avec l'école.
*/
return [
    // Jours de classe : 1 = lundi … 6 = samedi (ISO). Le mercredi après-midi
    // libre n'empêche pas d'y noter une séance du matin.
    'school_days' => [1, 2, 3, 4, 5, 6],

    // Un enseignant peut remplir une séance passée jusqu'à N jours après
    // (au-delà, il faut demander à la direction). Pas de séance dans le futur.
    'late_entry_days' => 14,

    // Le parent voit le travail à faire sur cette période (en jours).
    'parent_horizon_days' => 14,

    // Une matière est signalée « en retard de remplissage » à la direction
    // quand sa dernière séance date de plus de N jours de classe.
    'stale_after_days' => 7,
];
