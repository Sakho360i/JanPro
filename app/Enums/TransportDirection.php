<?php

namespace App\Enums;

/** Trajets pris par un élève inscrit au transport. */
enum TransportDirection: string
{
    case AllerRetour = 'aller_retour';
    case Aller = 'aller';
    case Retour = 'retour';

    public function label(): string
    {
        return match ($this) {
            self::AllerRetour => 'Aller et retour',
            self::Aller => 'Aller seul (matin)',
            self::Retour => 'Retour seul (soir)',
        };
    }

    public function covers(TripPeriod $period): bool
    {
        return match ($this) {
            self::AllerRetour => true,
            self::Aller => $period === TripPeriod::Matin,
            self::Retour => $period === TripPeriod::Soir,
        };
    }

    /** @return list<string> Valeurs qui couvrent le trajet donné (pour les requêtes). */
    public static function valuesCovering(TripPeriod $period): array
    {
        return array_values(array_map(fn (self $d) => $d->value, array_filter(self::cases(), fn (self $d) => $d->covers($period))));
    }
}
