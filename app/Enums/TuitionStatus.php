<?php

namespace App\Enums;

/** Situation d'un élève pour la mensualité du mois. */
enum TuitionStatus: string
{
    case Payee = 'payees';
    case Attente = 'attente';
    case Retard = 'retard';

    public function label(): string
    {
        return match ($this) {
            self::Payee => 'Payée',
            self::Attente => 'En attente',
            self::Retard => 'En retard',
        };
    }

    public function filterLabel(): string
    {
        return match ($this) {
            self::Payee => 'Payées',
            self::Attente => 'En attente',
            self::Retard => 'En retard',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::Payee => 'paid',
            self::Attente => 'wait',
            self::Retard => 'late',
        };
    }
}
