<?php

namespace App\Services\Timetable;

use App\Enums\Cycle;
use App\Models\Classroom;
use App\Models\TimetableSlot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Lecture de la grille horaire (config/emplois.php) et mise en forme des emplois du temps. */
class Timetable
{
    /** @return array<int, string> jour ISO => libellé */
    public static function days(): array
    {
        return config('emplois.days');
    }

    /** @return array<int, array{start: string, end: string, half: string}> */
    public static function periods(): array
    {
        return config('emplois.periods');
    }

    public static function isOptional(int $weekday): bool
    {
        return in_array($weekday, config('emplois.optional_days', []), true);
    }

    /**
     * Jours à afficher : les jours facultatifs sans aucun cours sont masqués
     * si $hideEmptyOptional (vues enseignant et parent).
     *
     * @return array<int, string>
     */
    public static function visibleDays(array $grid, bool $hideEmptyOptional): array
    {
        return array_filter(self::days(), fn ($label, $d) => ! $hideEmptyOptional || ! self::isOptional($d)
            || collect($grid[$d] ?? [])->contains(fn ($c) => $c['slot'] !== null), ARRAY_FILTER_USE_BOTH);
    }

    /** Nombre de créneaux de cours hors jours facultatifs. */
    public static function regularOpenCount(): int
    {
        $n = 0;
        foreach (array_keys(self::days()) as $d) {
            foreach (array_keys(self::periods()) as $p) {
                $n += ! self::isOptional($d) && self::isOpen($d, $p) ? 1 : 0;
            }
        }

        return $n;
    }

    public static function isOpen(int $weekday, int $period): bool
    {
        return isset(self::days()[$weekday], self::periods()[$period])
            && ! in_array($period, config("emplois.closed.$weekday", []), true);
    }

    /** Nombre de créneaux de cours dans la semaine. */
    public static function openCount(): int
    {
        $n = 0;
        foreach (array_keys(self::days()) as $d) {
            foreach (array_keys(self::periods()) as $p) {
                $n += self::isOpen($d, $p) ? 1 : 0;
            }
        }

        return $n;
    }

    /** « 8 h », « 10 h 15 ». */
    public static function hour(string $time): string
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h.' h'.($m ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }

    public static function range(int $period, int $length = 1): string
    {
        $periods = self::periods();
        $last = $periods[$period + $length - 1] ?? $periods[$period];

        return self::hour($periods[$period]['start']).' – '.self::hour($last['end']);
    }

    /** « lundi de 8 h à 9 h ». */
    public static function describe(int $weekday, int $period): string
    {
        $p = self::periods()[$period] ?? null;
        $day = mb_strtolower(self::days()[$weekday] ?? '?');

        return $p ? $day.' de '.self::hour($p['start']).' à '.self::hour($p['end']) : $day;
    }

    /** Créneau suivant dans la même demi-journée, s'il est ouvert. */
    public static function next(int $weekday, int $period): ?int
    {
        $periods = self::periods();
        $next = $period + 1;

        return isset($periods[$next]) && $periods[$next]['half'] === $periods[$period]['half'] && self::isOpen($weekday, $next)
            ? $next : null;
    }

    /** Clé du programme (config/notes.php, config/emplois.php) selon le cycle et la série. */
    public static function curriculumKey(Classroom $classroom): string
    {
        return match ($classroom->cycle) {
            Cycle::Elementaire => 'elementaire',
            Cycle::College => 'college',
            Cycle::Lycee => str_contains($classroom->name, 'L') ? 'lycee_l' : 'lycee_s',
        };
    }

    /** @return array<string, int> matière => heures par semaine */
    public static function weeklyHours(Classroom $classroom): array
    {
        return config('emplois.weekly_hours.'.self::curriculumKey($classroom), []);
    }

    /**
     * Grille jour × créneau. Les séances consécutives identiques (même matière,
     * enseignant, salle et classe) sont fusionnées : la première porte « span ».
     *
     * @param  Collection<int, TimetableSlot>  $slots
     * @return array<int, array<int, array{slot: ?TimetableSlot, span: int, hidden: bool, open: bool}>>
     */
    public static function grid(Collection $slots): array
    {
        $byCell = $slots->keyBy(fn ($s) => $s->weekday.'-'.$s->period);
        $grid = [];
        foreach (array_keys(self::days()) as $d) {
            foreach (array_keys(self::periods()) as $p) {
                $grid[$d][$p] = ['slot' => $byCell->get("$d-$p"), 'span' => 1, 'hidden' => false, 'open' => self::isOpen($d, $p)];
            }
            foreach (array_keys(self::periods()) as $p) {
                $cell = $grid[$d][$p];
                if ($cell['hidden'] || ! $cell['slot']) {
                    continue;
                }
                $q = $p;
                // Fusion visuelle seulement entre créneaux qui se touchent (pas à travers une pause).
                while (($n = self::next($d, $q)) !== null && self::periods()[$q]['end'] === self::periods()[$n]['start']
                    && self::sameLesson($cell['slot'], $grid[$d][$n]['slot'])) {
                    $grid[$d][$n]['hidden'] = true;
                    $grid[$d][$p]['span']++;
                    $q = $n;
                }
            }
        }

        return $grid;
    }

    private static function sameLesson(TimetableSlot $a, ?TimetableSlot $b): bool
    {
        return $b !== null && $a->classroom_id === $b->classroom_id && $a->subject_id === $b->subject_id
            && $a->teacher_id === $b->teacher_id && $a->room_id === $b->room_id;
    }

    /** Jour ISO de la date s'il s'agit d'un jour de classe, sinon null. */
    public static function schoolDay(Carbon $date): ?int
    {
        return isset(self::days()[$date->dayOfWeekIso]) ? $date->dayOfWeekIso : null;
    }
}
