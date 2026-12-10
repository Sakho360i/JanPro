<?php

namespace App\Enums;

enum JustificationStatus: string
{
    case EnAttente = 'en_attente';
    case Acceptee = 'acceptee';
    case Refusee = 'refusee';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'Justificatif à examiner',
            self::Acceptee => 'Justifiée',
            self::Refusee => 'Justificatif refusé',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::EnAttente => 'wait',
            self::Acceptee => 'paid',
            self::Refusee => 'late',
        };
    }
}
