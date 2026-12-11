<?php

namespace App\Services\Enrolment;

use App\Models\Classroom;
use App\Models\RegistrationFee;
use App\Models\SchoolYear;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Années ouvertes aux inscriptions, préparation de l'année suivante et passage des niveaux. */
class SchoolYears
{
    /** Années pour lesquelles on peut encore s'inscrire : l'année en cours et les suivantes. */
    public function open(): Collection
    {
        return SchoolYear::query()
            ->whereDate('ends_on', '>=', Carbon::today()->toDateString())
            ->orderBy('starts_on')
            ->get();
    }

    /** Année suivant l'année en cours, si elle a été préparée. */
    public function next(): ?SchoolYear
    {
        $current = SchoolYear::current();

        return $current
            ? SchoolYear::whereDate('starts_on', '>', $current->starts_on->toDateString())->orderBy('starts_on')->first()
            : null;
    }

    /**
     * Crée l'année suivante avec les mêmes classes et mensualités que l'année en
     * cours. Sans effet si elle existe déjà.
     */
    public function prepareNext(): ?SchoolYear
    {
        $current = SchoolYear::current();
        if (! $current) {
            return null;
        }
        if ($next = $this->next()) {
            return $next;
        }

        return DB::transaction(function () use ($current) {
            [$a, $b] = array_map('intval', explode('-', $current->label));
            $next = SchoolYear::create([
                'label' => ($a + 1).'-'.($b + 1),
                'starts_on' => $current->starts_on->copy()->addYear(),
                'ends_on' => $current->ends_on->copy()->addYear(),
                'is_current' => false,
            ]);
            // La grille des frais d'inscription est reprise ; la direction l'ajuste ensuite.
            foreach (RegistrationFee::where('school_year_id', $current->id)->get() as $fee) {
                RegistrationFee::create(['school_year_id' => $next->id] + $fee->only('level', 'new_amount', 'reenrolment_amount'));
            }
            foreach ($current->classrooms()->orderBy('id')->get() as $classroom) {
                Classroom::create([
                    'school_year_id' => $next->id,
                    'name' => $classroom->name,
                    'level' => $classroom->level,
                    'cycle' => $classroom->cycle,
                    'monthly_fee' => $classroom->monthly_fee,
                ]);
            }

            return $next;
        });
    }

    /** @return list<string> */
    public function levels(): array
    {
        return config('inscriptions.levels');
    }

    /** Niveau supérieur (null après la terminale ou pour un niveau inconnu). */
    public function nextLevel(?string $level): ?string
    {
        $levels = $this->levels();
        $i = array_search($level, $levels, true);

        return $i === false ? null : ($levels[$i + 1] ?? null);
    }
}
