<?php

/*
| Module « Messages / Communication parents ». Valeurs provisoires, à valider avec l'école.
*/
return [
    // Nom court ajouté en tête de chaque SMS / WhatsApp pour que le parent reconnaisse l'école.
    'sms_signature' => env('JANGPRO_SMS_SIGNATURE', 'Les Baobabs'),

    // Un SMS au-delà de 2 morceaux coûte cher et se lit mal : refusé.
    'sms_max_segments' => 2,

    // Messages vocaux : fichier enregistré sur le téléphone (dictaphone, WhatsApp…).
    'audio' => [
        'max_kb' => 4096, // ~ 4 minutes en m4a / ogg
        'disk' => 'local', // disque privé : jamais servi directement, lecture après contrôle d'accès
        'extensions' => ['m4a', 'mp3', 'ogg', 'oga', 'opus', 'webm', 'wav', 'aac', 'amr', '3gp'],
        // Contenu réel du fichier (les enregistreurs Android produisent parfois du « video/3gpp » ou « video/webm »).
        'mimetypes' => ['audio/*', 'video/webm', 'video/3gpp', 'video/mp4'],
    ],
];
