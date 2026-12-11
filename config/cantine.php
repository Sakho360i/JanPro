<?php

/*
| Module « Cantine ». Toutes les valeurs ci-dessous sont PROVISOIRES : elles
| doivent être validées avec l'école avant une mise en service.
*/
return [
    // Forfait mensuel par cycle, en FCFA. Facturé en entier quel que soit le
    // nombre de repas pris (pas de remboursement des absences).
    'monthly_price' => [
        'elementaire' => 15000,
        'college' => 17500,
        'lycee' => 17500,
    ],

    // Jours de service : 1 = lundi … 5 = vendredi (ISO).
    'service_days' => [1, 2, 3, 4, 5],

    // Une inscription ou un arrêt demandé par un parent prend effet au 1er du
    // mois suivant. La direction et le secrétariat peuvent choisir la date.
    'parent_changes_next_month' => true,

    // Une inscription qui démarre en cours de mois est facturée tout de suite,
    // au forfait complet (pas de prorata).
    'bill_started_month' => true,
];
