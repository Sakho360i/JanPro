<?php

namespace Database\Seeders;

use App\Enums\HomeworkKind;
use App\Models\ClassroomSubject;
use App\Models\LessonEntry;
use App\Models\LogbookVisa;
use App\Models\User;
use App\Services\Logbook\LogbookWeek;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Cahier de textes FICTIF (à lancer après DemoGradesSeeder) : trois semaines de
 * séances pour les matières qui ont un enseignant (CM2 A avec M. Sène, maths de
 * 4e B et 3e A avec Mme Touré), du travail à faire pour les jours qui viennent,
 * la semaine dernière du CM2 A visée par la direction. La 3e A n'a rien depuis
 * neuf jours, pour montrer l'alerte « en retard » côté direction.
 */
class DemoLogbookSeeder extends Seeder
{
    /** Séances type par matière : [titre, contenu, type de travail|null, consigne]. */
    private const LESSONS = [
        'Français' => [
            ['Le passé simple des verbes du 1er groupe', 'Conjugaison, lecture du texte « Le baobab de Thiès ».', 'exercices', 'Exercices 2 et 3 page 64 du livre de conjugaison.'],
            ['Dictée préparée', 'Mots difficiles du texte, accords dans le groupe nominal.', 'lecon', 'Apprendre les mots de la dictée (liste dans le cahier).'],
            ['Expression écrite : raconter un souvenir', 'Plan du récit, temps du passé.', 'exercices', 'Rédiger le brouillon du récit (10 lignes).'],
            ['Lecture suivie : chapitre 4', 'Questions de compréhension à l\'oral.', null, ''],
        ],
        'Mathématiques' => [
            ['Les fractions décimales', 'Écriture fractionnaire et nombres décimaux.', 'exercices', 'Exercices 4, 5 et 6 page 52.'],
            ['Périmètre et aire du rectangle', 'Formules, unités, problèmes de jardin.', 'lecon', 'Apprendre les formules du périmètre et de l\'aire.'],
            ['Problèmes de proportionnalité', 'Tableaux de proportionnalité, règle de trois.', 'exercices', 'Problème n° 3 page 71.'],
            ['Correction du devoir', 'Reprise des erreurs fréquentes.', null, ''],
        ],
        'Sciences d\'observation' => [
            ['La germination', 'Expérience du haricot dans le coton.', 'exercices', 'Observer le haricot et noter sa taille chaque jour.'],
            ['Les états de l\'eau', 'Solide, liquide, gazeux ; le cycle de l\'eau.', 'lecon', 'Apprendre le schéma du cycle de l\'eau.'],
        ],
        'Histoire-Géographie' => [
            ['Les régions du Sénégal', 'Carte des 14 régions et leurs chefs-lieux.', 'lecon', 'Savoir placer les 14 régions sur la carte.'],
            ['Lat Dior et la résistance', 'Récit et frise chronologique.', 'lecon', 'Apprendre la frise chronologique.'],
        ],
        'Éducation civique' => [
            ['Les symboles de la République', 'Drapeau, hymne, devise.', 'lecon', 'Apprendre la devise et le premier couplet de l\'hymne.'],
        ],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('Les données de démonstration sont interdites en production.');
        }

        mt_srand(2028);
        $today = Carbon::today();
        $director = User::where('email', 'directeur@copak.test')->first();

        DB::transaction(function () use ($today, $director) {
            // Seulement M. Sène et Mme Touré : les autres enseignants fictifs
            // (emplois du temps) gardent un cahier vide.
            $teachers = User::whereIn('email', ['enseignant@copak.test', 'maths@copak.test'])->pluck('id');
            $assignments = ClassroomSubject::with(['classroom', 'subject'])->whereIn('teacher_id', $teachers)
                ->whereHas('classroom', fn ($q) => $q->whereIn('name', ['CM2 A', '4e B', '3e A']))->get();

            foreach ($assignments as $a) {
                $list = self::LESSONS[$a->subject->name] ?? self::LESSONS['Mathématiques'];
                // Élémentaire : chaque matière 2 à 3 fois par semaine ; collège : maths 3 fois.
                $days = $a->classroom->name === 'CM2 A' ? $this->days($today, 21, $a->subject->name === 'Français' || $a->subject->name === 'Mathématiques' ? [1, 2, 4, 5] : [2, 4]) : $this->days($today, 21, [1, 3, 5]);
                // 3e A : rien depuis 9 jours (retard de remplissage).
                if ($a->classroom->name === '3e A') {
                    $days = $days->filter(fn (Carbon $d) => $d->lt($today->copy()->subDays(9)));
                }

                foreach ($days->values() as $i => $day) {
                    [$title, $content, $kind, $homework] = $list[$i % count($list)];
                    $entry = new LessonEntry([
                        'held_on' => $day->toDateString(),
                        'title' => $title,
                        'content' => $content,
                        'homework_kind' => $kind,
                        'homework' => $kind ? $homework : null,
                        'homework_due_on' => $kind ? $this->nextSchoolDay($day, $kind === HomeworkKind::Lecon->value ? 3 : 2)->toDateString() : null,
                    ]);
                    $entry->classroom_subject_id = $a->id;
                    $entry->created_by = $a->teacher_id;
                    $entry->save();
                }
            }

            // Contrôle annoncé en 4e B pour la semaine prochaine (visible par les parents).
            $maths4B = $assignments->first(fn ($a) => $a->classroom->name === '4e B' && $a->subject->name === 'Mathématiques');
            $last = $maths4B ? LessonEntry::where('classroom_subject_id', $maths4B->id)->latest('held_on')->first() : null;
            $last?->update([
                'homework_kind' => HomeworkKind::Controle->value,
                'homework' => 'Contrôle sur le théorème de Thalès : réviser le cours et les exercices corrigés.',
                'homework_due_on' => $this->nextSchoolDay($last->held_on, 4)->toDateString(),
            ]);

            // Visa de la semaine dernière pour le CM2 A.
            $cm2 = $assignments->first(fn ($a) => $a->classroom->name === 'CM2 A')?->classroom;
            if ($cm2) {
                $visa = new LogbookVisa(['comment' => 'Cahier bien tenu. Penser à noter les devoirs du samedi.']);
                $visa->classroom_id = $cm2->id;
                $visa->week_start = LogbookWeek::start($today)->subWeek();
                $visa->signed_by = $director?->id;
                $visa->signed_at = LogbookWeek::start($today)->subDays(2)->setTime(11, 15);
                $visa->save();
            }
        });
    }

    /** Jours (ISO 1-6) des N derniers jours, aujourd'hui compris. */
    private function days(Carbon $today, int $span, array $isoDays)
    {
        return collect(range($span, 0))
            ->map(fn (int $n) => $today->copy()->subDays($n))
            ->filter(fn (Carbon $d) => in_array($d->dayOfWeekIso, $isoDays, true));
    }

    private function nextSchoolDay(Carbon $from, int $days): Carbon
    {
        $d = $from->copy()->addDays($days);
        while (! in_array($d->dayOfWeekIso, config('cahier.school_days'), true)) {
            $d->addDay();
        }

        return $d;
    }
}
