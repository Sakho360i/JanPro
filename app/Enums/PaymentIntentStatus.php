<?php

namespace App\Enums;

enum PaymentIntentStatus: string
{
    case EnAttente = 'en_attente';
    case Reussi = 'reussi';
    case Echoue = 'echoue';
    case Annule = 'annule';
}
