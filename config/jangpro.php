<?php

return [
    'school' => [
        'name' => env('JANGPRO_SCHOOL_NAME', 'Groupe scolaire Les Baobabs'),
        'city' => env('JANGPRO_SCHOOL_CITY', 'Thiès'),
    ],
    // Jour du mois où la mensualité est exigible. Après ce jour, elle passe en retard.
    'fee_due_day' => 15, // À confirmer avec l'école (règle d'échéance non tranchée dans les maquettes).

    /*
    | Prestataires externes. Seule la simulation existe dans ce prototype :
    | aucun SMS ni aucun paiement réel n'est envoyé. Pour brancher Wave ou
    | Orange Money, implémenter App\Contracts\PaymentProvider et l'enregistrer
    | dans AppServiceProvider sous un nouveau nom de pilote.
    */
    'messaging' => ['driver' => env('JANGPRO_MESSAGING_DRIVER', 'simulation')],
    'payments' => ['driver' => env('JANGPRO_PAYMENTS_DRIVER', 'simulation')],

    /*
    | Relances automatiques (maquette page 2). Chaque règle part d'un point de
    | référence : le 1er du mois de la mensualité (« debut_mois ») ou son
    | échéance (« echeance »), plus un décalage en jours. J+5 et J+10 sont
    | comptés depuis l'échéance : interprétation à confirmer avec l'école.
    | Une mensualité ne reçoit qu'une relance automatique par passage : la règle
    | la plus avancée qui s'applique, si elle n'a pas déjà été envoyée.
    */
    'reminders' => [
        'send_at' => '09:00',
        'rules' => [
            ['key' => 'lien_paiement', 'label' => 'Le 1er du mois : lien de paiement par SMS', 'anchor' => 'debut_mois', 'offset' => 0, 'channels' => ['sms']],
            ['key' => 'rappel_j5', 'label' => 'J+5 : rappel WhatsApp', 'anchor' => 'echeance', 'offset' => 5, 'channels' => ['whatsapp']],
            ['key' => 'rappel_j10', 'label' => 'J+10 : rappel SMS et appel du secrétariat', 'anchor' => 'echeance', 'offset' => 10, 'channels' => ['sms', 'appel']],
        ],
    ],
];
