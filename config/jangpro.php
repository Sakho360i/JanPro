<?php

return [
    'school' => [
        'name' => env('JANGPRO_SCHOOL_NAME', 'Groupe scolaire Les Baobabs'),
        'city' => env('JANGPRO_SCHOOL_CITY', 'Thiès'),
    ],
    // Jour du mois où la mensualité est exigible. Après ce jour, elle passe en retard.
    'fee_due_day' => 15, // À confirmer avec l'école (règle d'échéance non tranchée dans les maquettes).
];
