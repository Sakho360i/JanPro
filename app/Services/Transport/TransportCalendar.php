<?php

namespace App\Services\Transport;

use App\Enums\TripPeriod;
use Illuminate\Support\Carbon;

/** Jours de ramassage et trajet en cours (matin ou soir). */
class TransportCalendar
{
    public static function isSchoolDay(Carbon $day): bool
    {
        return in_array($day->dayOfWeekIso, array_map('intval', config('transport.days')), true);
    }

    /** Trajet à ouvrir par défaut : le matin avant « evening_from », le soir ensuite. */
    public static function currentPeriod(Carbon $now): TripPeriod
    {
        return $now->format('H:i') < config('transport.evening_from') ? TripPeriod::Matin : TripPeriod::Soir;
    }

    /** Nombre de jours de ramassage entre deux dates incluses. */
    public static function countSchoolDays(Carbon $from, Carbon $to): int
    {
        $n = 0;
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $n += self::isSchoolDay($d) ? 1 : 0;
        }

        return $n;
    }
}
