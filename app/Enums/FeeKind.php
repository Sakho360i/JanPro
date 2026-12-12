<?php

namespace App\Enums;

/** Nature d'une somme due : mensualité, frais d'inscription, forfait cantine ou transport du mois. */
enum FeeKind: string
{
    case Mensualite = 'mensualite';
    case Inscription = 'inscription';
    case Cantine = 'cantine';
    case Transport = 'transport';

    public function label(): string
    {
        return match ($this) {
            self::Mensualite => 'Mensualité',
            self::Inscription => "Frais d'inscription",
            self::Cantine => 'Cantine',
            self::Transport => 'Transport',
        };
    }
}
