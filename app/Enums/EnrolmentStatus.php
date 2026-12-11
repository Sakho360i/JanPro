<?php

namespace App\Enums;

enum EnrolmentStatus: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Refusee = 'refusee';

    public function label(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validée',
            self::Refusee => 'Refusée',
        };
    }

    public function filterLabel(): string
    {
        return match ($this) {
            self::EnAttente => 'En attente',
            self::Validee => 'Validées',
            self::Refusee => 'Refusées',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::EnAttente => 'wait',
            self::Validee => 'paid',
            self::Refusee => 'late',
        };
    }
}
