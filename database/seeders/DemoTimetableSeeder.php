<?php

namespace Database\Seeders;

use App\Enums\Cycle;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Room;
use App\Models\SchoolYear;
use App\Models\User;
use App\Services\Timetable\Timetable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Emplois du temps de démonstration : salles, enseignants FICTIFS pour toutes
 * les matières, et une semaine type sans conflit pour chacune des 21 classes.
 * Volontairement incomplet à deux endroits pour la démo : l'espagnol n'a pas
 * d'enseignant (à recruter) et il reste une heure d'anglais à placer en 2nde L.
 */
class DemoTimetableSeeder extends Seeder
{
    /** Noms des enseignants fictifs ajoutés (en plus de M. Sène et Mme Touré). */
    private const NAMES = [
        'Mme Faye', 'M. Ndour', 'Mme Gaye', 'M. Kane', 'Mme Seck', 'M. Camara', 'Mme Dieng', 'M. Niang',
        'Mme Wade', 'M. Mbengue', 'Mme Diatta', 'M. Badji', 'Mme Cissé', 'M. Thiam', 'Mme Ndao', 'M. Diouf',
        'Mme Tall', 'M. Diagne', 'Mme Ly', 'M. Samb', 'Mme Ndoye', 'M. Coly', 'Mme Mendy', 'M. Gomis',
        'Mme Sall', 'M. Dramé', 'Mme Bèye', 'M. Senghor', 'Mme Guèye', 'M. Mané', 'Mme Kébé', 'M. Touré',
        'Mme Diop', 'M. Fall', 'Mme Ba', 'M. Sarr',
    ];

    /** Heures maximum par enseignant du secondaire. */
    private const MAX_LOAD = 20;

    /** Matières enseignées par blocs de 2 heures. */
    private const DOUBLE = ['Sciences de la vie et de la terre', 'Sciences physiques', 'Éducation physique'];

    private int $nameIndex = 0;

    private string $password;

    /** @var array<string, array<string, true>> occupation « type:id » => « jour-créneau » */
    private array $busy = [];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        mt_srand(2028);
        $this->password = env('DEMO_PASSWORD') ?: 'demo-copak-2026';
        $year = SchoolYear::current();
        $classes = Classroom::where('school_year_id', $year->id)->orderBy('id')->get();

        DB::transaction(function () use ($classes, $year) {
            // Une salle par classe, plus les salles spécialisées.
            $home = [];
            foreach ($classes as $i => $class) {
                $home[$class->id] = Room::create(['name' => 'Salle '.($i + 1), 'capacity' => $class->cycle === Cycle::Elementaire ? 40 : 45]);
            }
            $lab = Room::create(['name' => 'Laboratoire', 'capacity' => 30]);
            $sports = [Room::create(['name' => 'Terrain de sport']), Room::create(['name' => 'Plateau multisport'])];
            Room::create(['name' => 'Salle informatique', 'capacity' => 24]);

            $teachers = $this->assignTeachers($classes);

            // Liste des séances à placer : blocs de 2 heures d'abord (salles de sport,
            // laboratoire), puis les heures simples. Plusieurs essais, on garde le meilleur.
            $tasks = [];
            foreach ($classes as $class) {
                $assignments = ClassroomSubject::where('classroom_id', $class->id)->with('subject')->get()->keyBy(fn ($cs) => $cs->subject->name);
                $hours = Timetable::weeklyHours($class);
                if ($class->name === '2nde L') {
                    $hours['Anglais']--; // heure laissée à placer pour la démo
                }
                foreach ($hours as $subject => $count) {
                    if (! ($cs = $assignments->get($subject))) {
                        continue;
                    }
                    $blocks = in_array($subject, self::DOUBLE, true)
                        ? array_merge(array_fill(0, intdiv($count, 2), 2), $count % 2 ? [1] : [])
                        : array_fill(0, $count, 1);
                    $rooms = match (true) {
                        $subject === 'Éducation physique' => $sports,
                        $subject === 'Sciences physiques' && $class->cycle === Cycle::Lycee => [$lab, $home[$class->id]],
                        default => [$home[$class->id]],
                    };
                    foreach ($blocks as $length) {
                        $tasks[] = ['class' => $class, 'cs' => $cs, 'length' => $length, 'rooms' => $rooms];
                    }
                }
            }
            usort($tasks, fn ($a, $b) => [$b['length'], $b['cs']->teacher_id ? 1 : 0] <=> [$a['length'], $a['cs']->teacher_id ? 1 : 0]);

            $best = null;
            for ($attempt = 0; $attempt < 40 && ($best === null || $best['missing'] > 0); $attempt++) {
                $this->busy = [];
                $used = [];
                $placedRows = [];
                $missing = 0;
                foreach ($tasks as $t) {
                    $key = $t['class']->id.'-'.$t['cs']->subject_id;
                    $placed = $this->place($t['class'], $t['cs']->teacher_id, $t['rooms'], $t['length'], $used[$key] ?? []);
                    if (! $placed) {
                        $missing += $t['length'];

                        continue;
                    }
                    [$day, $periods, $room] = $placed;
                    $used[$key][$day] = ($used[$key][$day] ?? 0) + 1;
                    foreach ($periods as $p) {
                        $placedRows[] = [$t['class']->id, $day, $p, $t['cs']->subject_id, $t['cs']->teacher_id, $room->id];
                    }
                }
                if ($best === null || $missing < $best['missing']) {
                    $best = ['missing' => $missing, 'rows' => $placedRows];
                }
            }

            $now = now();
            $rows = array_map(fn ($r) => [
                'school_year_id' => $year->id, 'classroom_id' => $r[0], 'weekday' => $r[1], 'period' => $r[2],
                'subject_id' => $r[3], 'teacher_id' => $r[4], 'room_id' => $r[5], 'created_at' => $now, 'updated_at' => $now,
            ], $best['rows']);
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('timetable_slots')->insert($chunk);
            }
        });
    }

    /**
     * Donne un enseignant à chaque matière de chaque classe (sauf l'espagnol) :
     * un instituteur par classe à l'élémentaire, des professeurs par matière ensuite.
     */
    private function assignTeachers($classes): void
    {
        $load = [];      // id enseignant => heures
        $pool = [];      // matière => [User]
        foreach (ClassroomSubject::whereNotNull('teacher_id')->with(['subject', 'classroom'])->get() as $cs) {
            if ($cs->classroom->cycle !== Cycle::Elementaire) {
                // Mme Touré garde ses deux classes de démonstration : elle n'entre pas dans le pool.
                $load[$cs->teacher_id] = ($load[$cs->teacher_id] ?? 0) + (Timetable::weeklyHours($cs->classroom)[$cs->subject->name] ?? 0);
            }
        }

        foreach ($classes as $class) {
            $assignments = ClassroomSubject::with('subject')->where('classroom_id', $class->id)->get();
            $hours = Timetable::weeklyHours($class);

            if ($class->cycle === Cycle::Elementaire) {
                $teacher = $assignments->firstWhere('teacher_id', '!=', null)?->teacher ?? $this->newTeacher();
                foreach ($assignments as $cs) {
                    $this->assign($cs, $teacher);
                }
                $teacher->classrooms()->syncWithoutDetaching([$class->id => ['subject' => 'Toutes matières']]);

                continue;
            }

            foreach ($assignments as $cs) {
                $name = $cs->subject->name;
                if ($cs->teacher_id || $name === 'Espagnol') {
                    continue; // déjà affecté (Mme Touré) ou poste à pourvoir
                }
                $need = $hours[$name] ?? 0;
                $teacher = collect($pool[$name] ?? [])->filter(fn ($t) => ($load[$t->id] ?? 0) + $need <= self::MAX_LOAD)
                    ->sortBy(fn ($t) => $load[$t->id] ?? 0)->first();
                if (! $teacher) {
                    $teacher = $this->newTeacher();
                    $pool[$name][$teacher->id] = $teacher;
                }
                $load[$teacher->id] = ($load[$teacher->id] ?? 0) + $need;
                $this->assign($cs, $teacher);
                $teacher->classrooms()->syncWithoutDetaching([$class->id => ['subject' => $name]]);
            }
        }
    }

    private function assign(ClassroomSubject $cs, User $teacher): void
    {
        $cs->teacher_id = $teacher->id;
        $cs->save();
    }

    private function newTeacher(): User
    {
        // Grand effectif (DEMO_EFFECTIF) : la liste est reprise avec un numéro (« Mme Faye 2 »).
        $round = intdiv($this->nameIndex, count(self::NAMES));
        $name = self::NAMES[$this->nameIndex++ % count(self::NAMES)].($round ? ' '.($round + 1) : '');
        $user = new User(['name' => $name, 'email' => 'prof.'.Str::slug(Str::after($name, ' ')).'@copak.test', 'password' => $this->password]);
        $user->role = Role::Enseignant;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    /**
     * Cherche un créneau libre pour la classe, l'enseignant et une des salles.
     * Préfère les jours où la matière n'a pas encore cours.
     *
     * @param  list<Room>  $rooms
     * @param  array<int, int>  $usedDays
     * @return array{0: int, 1: list<int>, 2: Room}|null
     */
    private function place(Classroom $class, ?int $teacherId, array $rooms, int $length, array $usedDays): ?array
    {
        $candidates = [];
        foreach (array_keys(Timetable::days()) as $d) {
            foreach (array_keys(Timetable::periods()) as $p) {
                if (Timetable::isOptional($d) || ! Timetable::isOpen($d, $p)) {
                    continue;
                }
                $periods = [$p];
                while (count($periods) < $length && ($n = Timetable::next($d, end($periods))) !== null) {
                    $periods[] = $n;
                }
                if (count($periods) === $length) {
                    $candidates[] = [$d, $periods];
                }
            }
        }
        shuffle($candidates);
        // Jours sans cette matière d'abord, puis matinées d'abord.
        usort($candidates, fn ($a, $b) => [$usedDays[$a[0]] ?? 0, $a[1][0] > 4] <=> [$usedDays[$b[0]] ?? 0, $b[1][0] > 4]);

        foreach ($candidates as [$d, $periods]) {
            $keys = array_map(fn ($p) => "$d-$p", $periods);
            if ($this->taken('c'.$class->id, $keys) || ($teacherId && $this->taken('t'.$teacherId, $keys))) {
                continue;
            }
            foreach ($rooms as $room) {
                if (! $this->taken('r'.$room->id, $keys)) {
                    foreach (['c'.$class->id, 'r'.$room->id] + ($teacherId ? [2 => 't'.$teacherId] : []) as $who) {
                        foreach ($keys as $k) {
                            $this->busy[$who][$k] = true;
                        }
                    }

                    return [$d, $periods, $room];
                }
            }
        }

        return null;
    }

    private function taken(string $who, array $keys): bool
    {
        foreach ($keys as $k) {
            if (isset($this->busy[$who][$k])) {
                return true;
            }
        }

        return false;
    }
}
