<?php

namespace App\Services\Logbook;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Semaines du cahier de textes : du lundi au samedi (config/cahier.php). */
class LogbookWeek
{
    public static function start(Carbon $day): Carbon
    {
        return $day->copy()->startOfDay()->startOfWeek(Carbon::MONDAY);
    }

    /** Lundi de la semaine demandée (?semaine=AAAA-MM-JJ), sinon de la semaine en cours. */
    public static function fromQuery(?string $value, Carbon $today): Carbon
    {
        if ($value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            try {
                return self::start(Carbon::createFromFormat('Y-m-d', $value));
            } catch (\Throwable) {
                // date invalide : semaine en cours
            }
        }

        return self::start($today);
    }

    /** Jours de classe de la semaine. @return Collection<int, Carbon> */
    public static function schoolDays(Carbon $monday): Collection
    {
        return collect(config('cahier.school_days'))
            ->map(fn (int $iso) => $monday->copy()->addDays($iso - 1));
    }

    public static function label(Carbon $monday): string
    {
        $end = $monday->copy()->addDays(max(config('cahier.school_days')) - 1);

        return 'Semaine du '.$monday->locale('fr')->isoFormat('D MMMM').' au '.$end->locale('fr')->isoFormat('D MMMM YYYY');
    }
}
