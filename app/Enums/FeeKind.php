<?php

namespace App\Enums;

/** Nature d'une somme due : mensualité de scolarité ou forfait cantine du mois. */
enum FeeKind: string
{
    case Mensualite = 'mensualite';
    case Cantine = 'cantine';

    public function label(): string
    {
        return match ($this) {
            self::Mensualite => 'Mensualité',
            self::Cantine => 'Cantine',
        };
    }
}
