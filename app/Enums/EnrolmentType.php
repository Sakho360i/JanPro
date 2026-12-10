<?php

namespace App\Enums;

enum EnrolmentType: string
{
    case Nouvelle = 'nouvelle';
    case Reinscription = 'reinscription';

    public function label(): string
    {
        return match ($this) {
            self::Nouvelle => 'Nouvelle inscription',
            self::Reinscription => 'Réinscription',
        };
    }
}
