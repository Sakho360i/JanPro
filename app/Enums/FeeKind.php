<?php

namespace App\Enums;

/** Nature d'une somme due : mensualité (facturée chaque mois) ou frais d'inscription. */
enum FeeKind: string
{
    case Mensualite = 'mensualite';
    case Inscription = 'inscription';

    public function label(): string
    {
        return match ($this) {
            self::Mensualite => 'Mensualité',
            self::Inscription => "Frais d'inscription",
        };
    }
}
