<?php

namespace App\Enums;

/** Nature d'une somme due : mensualité, frais d'inscription ou forfait cantine du mois. */
enum FeeKind: string
{
    case Mensualite = 'mensualite';
    case Inscription = 'inscription';
    case Cantine = 'cantine';

    public function label(): string
    {
        return match ($this) {
            self::Mensualite => 'Mensualité',
            self::Inscription => "Frais d'inscription",
            self::Cantine => 'Cantine',
        };
    }
}
