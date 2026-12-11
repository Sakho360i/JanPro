<?php

/*
| Module « Inscriptions en ligne ». Les valeurs marquées « provisoire » sont
| à confirmer avec l'école.
*/
return [
    // Niveaux dans l'ordre de passage (sert à proposer le niveau de réinscription).
    'levels' => ['CI', 'CP', 'CE1', 'CE2', 'CM1', 'CM2', '6e', '5e', '4e', '3e', '2nde', '1ère', 'Tle'],

    // Frais d'inscription par défaut en FCFA, quand la direction n'a rien saisi pour un
    // niveau dans la grille (Dossiers d'inscription > Frais). 0 = pas de frais.
    'fees' => [
        'nouvelle' => 20000,
        'reinscription' => 10000,
    ],
    // Délai de paiement des frais après validation, en jours (provisoire).
    'fee_due_days' => 15,

    // Préfixe des matricules créés à la validation : COP-27-0001 pour 2027-2028.
    'matricule_prefix' => env('JANGPRO_MATRICULE_PREFIX', 'COP'),

    // Pièces jointes : PDF, JPEG ou PNG, contrôlés sur le contenu du fichier.
    'uploads' => [
        'disk' => 'local', // disque privé (storage/app/private), jamais servi en direct
        'max_kb' => 4096,
        'mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    // Protection du formulaire public.
    'anti_abuse' => [
        'min_seconds' => 4,          // un humain met plus de 4 s à remplir le formulaire
        'max_minutes' => 120,        // jeton de formulaire valable 2 h
        'per_phone_pending' => 5,    // dossiers en attente au plus pour un même téléphone
        'daily_cap' => 200,          // dossiers en ligne au plus par jour, toutes origines
    ],

    // Lien d'activation du compte parent envoyé à la validation (minutes).
    'invitation_expire' => 7 * 24 * 60,
];
