<?php

namespace Database\Seeders;

use App\Enums\Cycle;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Evaluation;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Notes FICTIVES du 1er trimestre 2026-2027 (à lancer après DemoSchoolSeeder).
 * Reprend les maquettes : composition de maths de la 4e B en cours de saisie,
 * dernières notes d'Awa (CM2 A), bulletin annoncé pour le 18 décembre.
 */
class DemoGradesSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        mt_srand(2027);
        $year = SchoolYear::current();
        $now = now();

        DB::transaction(function () use ($year, $now) {
            $terms = collect([
                [1, '2026-10-01', '2026-12-19', '2026-12-18'],
                [2, '2027-01-05', '2027-03-26', '2027-04-02'],
                [3, '2027-04-06', '2027-07-10', '2027-07-16'],
            ])->map(fn ($t) => Term::create(['school_year_id' => $year->id, 'number' => $t[0], 'starts_on' => $t[1], 'ends_on' => $t[2], 'report_cards_on' => $t[3]]));
            $term = $terms[0];

            // Matières (ordre du bulletin) et coefficients par cycle (config/notes.php).
            $position = 0;
            $subjects = [];
            foreach (config('notes.subjects') as $list) {
                foreach (array_keys($list) as $name) {
                    $subjects[$name] ??= Subject::create(['name' => $name, 'position' => ++$position]);
                }
            }

            $sene = User::where('email', 'enseignant@baobabs.test')->first();
            $toure = User::where('email', 'maths@baobabs.test')->first();
            $classes = Classroom::where('school_year_id', $year->id)->get()->keyBy('name');

            foreach ($classes as $class) {
                $key = match ($class->cycle) {
                    Cycle::Elementaire => 'elementaire',
                    Cycle::College => 'college',
                    Cycle::Lycee => str_contains($class->name, 'L') ? 'lycee_l' : 'lycee_s',
                };
                foreach (config("notes.subjects.$key") as $name => $coef) {
                    $cs = new ClassroomSubject(['classroom_id' => $class->id, 'subject_id' => $subjects[$name]->id, 'coefficient' => $coef]);
                    $cs->teacher_id = match (true) {
                        $class->name === 'CM2 A' => $sene?->id,
                        in_array($class->name, ['4e B', '3e A'], true) && $name === 'Mathématiques' => $toure?->id,
                        default => null,
                    };
                    $cs->save();
                }
            }

            // Élèves de la maquette de saisie (4e B), en plus de Moussa Sarr.
            $named = [['Coumba', 'Diallo', 'F'], ['El Hadji', 'Diop', 'M'], ['Mariama', 'Kâ', 'F'], ['Abdou', 'Lô', 'M'], ['Astou', 'Thiam', 'F']];
            $others = Student::where('classroom_id', $classes['4e B']->id)->where('last_name', '!=', 'Sarr')->orderBy('id')->limit(count($named))->get();
            foreach ($others as $i => $s) {
                $s->update(['first_name' => $named[$i][0], 'last_name' => $named[$i][1], 'gender' => $named[$i][2]]);
            }

            // Niveau de chaque élève, pour des notes cohérentes d'une matière à l'autre.
            $ability = [];
            foreach (Student::pluck('id') as $id) {
                $ability[$id] = mt_rand(30, 85) / 100;
            }

            foreach ($classes as $class) {
                $scale = $class->cycle->gradingScale();
                $students = Student::where('classroom_id', $class->id)->get();
                foreach (ClassroomSubject::with('subject')->where('classroom_id', $class->id)->get() as $i => $cs) {
                    $plan = $scale === 10
                        ? [['devoir', $this->elementaryTitle($cs->subject->name), '2026-11-'.(10 + $i)], ['composition', null, '2026-12-0'.(2 + $i % 3)]]
                        : [['devoir', 'devoir n° 1', '2026-10-'.(20 + $i)], ['devoir', 'devoir n° 2', '2026-11-'.(16 + $i)], ['composition', null, '2026-12-0'.(1 + $i % 7)]];

                    // Maquette parent : dernières notes d'Awa (dictée 8, maths 7,5, sciences 9).
                    if ($class->name === 'CM2 A') {
                        $plan = match ($cs->subject->name) {
                            'Français' => [['devoir', 'rédaction', '2026-11-12'], ['composition', null, '2026-12-03'], ['devoir', 'dictée', '2026-12-09']],
                            'Mathématiques' => [['devoir', 'calcul', '2026-11-13'], ['composition', null, '2026-12-08']],
                            'Sciences d\'observation' => [['devoir', null, '2026-11-14'], ['composition', null, '2026-12-07']],
                            default => $plan,
                        };
                    }

                    foreach ($plan as [$kind, $title, $date]) {
                        $e = new Evaluation(['kind' => $kind, 'title' => $title, 'held_on' => $date]);
                        $e->classroom_id = $class->id;
                        $e->subject_id = $cs->subject_id;
                        $e->term_id = $term->id;
                        $e->scale = $scale;
                        $e->created_by = $cs->teacher_id;
                        $e->save();

                        // Composition de maths de la 4e B : saisie en cours (maquette page 4).
                        $inProgress = $class->name === '4e B' && $cs->subject->name === 'Mathématiques' && $kind === 'composition';
                        $rows = [];
                        foreach ($students as $n => $s) {
                            if ($inProgress && (in_array($s->last_name, ['Sarr', 'Thiam'], true) || $n % 9 === 8)) {
                                continue;
                            }
                            $absent = mt_rand(1, 100) <= 2;
                            $score = $absent ? null : $this->score($ability[$s->id], $scale);
                            $rows[] = ['evaluation_id' => $e->id, 'student_id' => $s->id, 'score' => $score, 'is_absent' => $absent, 'recorded_by' => $cs->teacher_id, 'created_at' => $now, 'updated_at' => $now];
                        }
                        if ($inProgress) {
                            $fixed = ['Diallo' => 14.5, 'Diop' => 9, 'Kâ' => 17, 'Lô' => 11];
                            foreach ($rows as &$row) {
                                $last = $students->firstWhere('id', $row['student_id'])->last_name;
                                if (isset($fixed[$last])) {
                                    [$row['score'], $row['is_absent']] = [$fixed[$last], false];
                                }
                            }
                            unset($row);
                        }
                        if ($class->name === 'CM2 A') {
                            $awa = $students->first(fn ($s) => $s->first_name === 'Awa' && $s->last_name === 'Ndiaye');
                            $awaScore = match (true) {
                                $title === 'dictée' => 8,
                                $cs->subject->name === 'Mathématiques' && $kind === 'composition' => 7.5,
                                $cs->subject->name === 'Sciences d\'observation' && $kind === 'composition' => 9,
                                default => null,
                            };
                            foreach ($rows as &$row) {
                                if ($awa && $awaScore !== null && $row['student_id'] === $awa->id) {
                                    [$row['score'], $row['is_absent']] = [$awaScore, false];
                                }
                            }
                            unset($row);
                        }
                        foreach (array_chunk($rows, 200) as $chunk) {
                            DB::table('grades')->insert($chunk);
                        }
                    }
                }
            }
        });
    }

    private function score(float $ability, int $scale): float
    {
        $raw = $ability * $scale + (mt_rand(-25, 25) / 100) * $scale * 0.5;

        return max(0, min($scale, round($raw * 2) / 2));
    }

    private function elementaryTitle(string $subject): ?string
    {
        return ['Français' => 'dictée', 'Mathématiques' => 'calcul', 'Histoire-Géographie' => null, 'Éducation civique' => null][$subject] ?? null;
    }
}
