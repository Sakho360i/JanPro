<?php

namespace App\Services\Canteen;

use App\Models\CanteenMenu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Jours de service de la cantine et menus d'une semaine. */
class CanteenCalendar
{
    public static function isServiceDay(Carbon $day): bool
    {
        return in_array($day->dayOfWeekIso, config('cantine.service_days'), true);
    }

    /** Lundi de la semaine à afficher : le week-end, on montre déjà la semaine suivante. */
    public static function weekStart(Carbon $day): Carbon
    {
        $day = $day->copy()->startOfDay();

        return $day->isWeekend() ? $day->next(Carbon::MONDAY) : $day->startOfWeek(Carbon::MONDAY);
    }

    /** @return list<Carbon> Jours de service de la semaine commençant à $monday. */
    public static function serviceDays(Carbon $monday): array
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $monday->copy()->addDays($i);
            if (self::isServiceDay($d)) {
                $days[] = $d;
            }
        }

        return $days;
    }

    /** @return Collection<string, CanteenMenu> Menus de la semaine, indexés par date AAAA-MM-JJ. */
    public static function menus(Carbon $monday): Collection
    {
        return CanteenMenu::whereDate('date', '>=', $monday->toDateString())
            ->whereDate('date', '<=', $monday->copy()->addDays(6)->toDateString())
            ->get()->keyBy(fn (CanteenMenu $m) => $m->date->toDateString());
    }

    /** Nombre de jours de service entre deux dates incluses. */
    public static function countServiceDays(Carbon $from, Carbon $to): int
    {
        $n = 0;
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $n += self::isServiceDay($d) ? 1 : 0;
        }

        return $n;
    }
}
