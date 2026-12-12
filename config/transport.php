<?php

/*
| Module « Transport scolaire ». Toutes les valeurs ci-dessous sont PROVISOIRES :
| elles doivent être validées avec l'école avant une mise en service.
*/
return [
    // Forfait mensuel aller-retour par zone (1 = proche de l'école, 3 = loin), en FCFA.
    // Facturé en entier quel que soit le nombre de trajets (pas de prorata).
    'monthly_price' => [
        1 => 10000,
        2 => 12500,
        3 => 15000,
    ],

    // Aller seul ou retour seul : pourcentage du forfait aller-retour (arrondi à 500 FCFA).
    'one_way_percent' => 60,

    // Jours de ramassage : 1 = lundi … 5 = vendredi (ISO).
    'days' => [1, 2, 3, 4, 5],

    // Avant cette heure, l'écran de l'accompagnateur ouvre le trajet du matin, après, celui du soir.
    'evening_from' => '11:00',

    // Une inscription ou un arrêt demandé par un parent prend effet au 1er du mois suivant.
    'parent_changes_next_month' => true,

    // Une inscription qui démarre en cours de mois est facturée tout de suite, au forfait complet.
    'bill_started_month' => true,

    // SMS au parent quand l'enfant n'est pas monté dans le bus (une fois par trajet).
    'sms_when_absent' => true,

    // Un pointage fait sans réseau peut être envoyé jusqu'à 3 jours plus tard.
    'max_offline_days' => 3,

    // Alerte « bus en retard » : un nouvel SMS au plus toutes les 15 minutes par trajet.
    'delay_sms_every_minutes' => 15,

    // Alerte sur les papiers du véhicule et le permis du chauffeur, N jours avant l'échéance.
    'document_warning_days' => 30,
];
