<?php

namespace App\Enums;

/** Trajet du matin (maison → école) ou du soir (école → maison). */
enum TripPeriod: string
{
    case Matin = 'matin';
    case Soir = 'soir';

    public function label(): string
    {
        return match ($this) {
            self::Matin => 'Matin',
            self::Soir => 'Soir',
        };
    }

    public function longLabel(): string
    {
        return match ($this) {
            self::Matin => 'Ramassage du matin',
            self::Soir => 'Retour du soir',
        };
    }
}
