<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\TimetableSlot;
use App\Services\Timetable\Timetable;
use Database\Seeders\DemoGradesSeeder;
use Database\Seeders\DemoSchoolSeeder;
use Database\Seeders\DemoTimetableSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Jeu de démonstration du module « Emplois du temps ». */
class TimetableDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    // --- Données de démonstration --------------------------------------------

    public function test_demo_timetables_have_no_conflicts(): void
    {
        $this->seed([DemoSchoolSeeder::class, DemoGradesSeeder::class, DemoTimetableSeeder::class]);

        $this->assertGreaterThan(400, TimetableSlot::count());
        foreach (['classroom_id', 'teacher_id', 'room_id'] as $col) {
            $dupes = TimetableSlot::whereNotNull($col)->selectRaw("$col, weekday, period, count(*) as n")
                ->groupBy($col, 'weekday', 'period')->havingRaw('count(*) > 1')->count();
            $this->assertSame(0, $dupes, "conflit sur $col");
        }
        // Aucun cours le mercredi après-midi ; samedi vide par défaut.
        $this->assertSame(0, TimetableSlot::where('weekday', 3)->whereIn('period', [5, 6])->count());
        $this->assertSame(0, TimetableSlot::where('weekday', 6)->count());
        // Tout est placé sauf l'heure volontairement laissée.
        $expected = Classroom::all()->sum(fn ($c) => array_sum(Timetable::weeklyHours($c)));
        $this->assertSame($expected - 1, TimetableSlot::count());
        // L'heure d'anglais volontairement laissée à placer en 2nde L.
        $secondeL = Classroom::where('name', '2nde L')->first();
        $this->assertSame(array_sum(Timetable::weeklyHours($secondeL)) - 1, $secondeL->timetableSlots()->count());
        // M. Sène fait toute la semaine du CM2 A.
        $cm2 = Classroom::where('name', 'CM2 A')->first();
        $this->assertSame(['enseignant@copak.test'], $cm2->timetableSlots()->with('teacher')->get()->pluck('teacher.email')->unique()->values()->all());
    }
}
