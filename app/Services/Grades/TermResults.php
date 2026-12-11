<?php

namespace App\Services\Grades;

use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Evaluation;
use App\Models\Grade;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Support\Collection;

/**
 * Résultats d'une classe pour un trimestre : charge les notes puis délègue le
 * calcul à GradeCalculator. Sert à l'écran de la direction et aux bulletins.
 */
class TermResults
{
    public function __construct(
        public readonly Classroom $classroom,
        public readonly Term $term,
        public readonly int $scale,
        /** @var Collection<int, Student> */
        public readonly Collection $students,
        /** @var Collection<int, ClassroomSubject> */
        public readonly Collection $subjects,
        /** @var Collection<int, Evaluation> */
        public readonly Collection $evaluations,
        public readonly array $results,
    ) {}

    public static function for(Classroom $classroom, Term $term): self
    {
        return self::forMany(collect([$classroom]), $term)->first();
    }

    /**
     * Résultats de plusieurs classes en quelques requêtes (pas une série par classe) :
     * l'écran de suivi de la direction affiche toutes les classes de l'école.
     *
     * @param  Collection<int, Classroom>  $classrooms
     * @return Collection<int, self> indexée par id de classe
     */
    public static function forMany(Collection $classrooms, Term $term): Collection
    {
        $ids = $classrooms->pluck('id')->all();
        $students = Student::whereIn('classroom_id', $ids)->orderBy('last_name')->orderBy('first_name')->orderBy('id')->get()->groupBy('classroom_id');
        $subjects = ClassroomSubject::with(['subject', 'teacher'])->whereIn('classroom_id', $ids)->get()->groupBy('classroom_id');
        $evaluations = Evaluation::whereIn('classroom_id', $ids)->where('term_id', $term->id)
            ->withCount(['grades as entered_count' => fn ($q) => $q->where(fn ($q) => $q->whereNotNull('score')->orWhere('is_absent', true))])
            ->orderBy('held_on')->orderBy('id')->get()->groupBy('classroom_id');

        // Notes brutes (sans objets Eloquent : plusieurs dizaines de milliers de lignes pour toute l'école).
        $scores = [];
        $evaluationIds = $evaluations->flatten()->pluck('id');
        foreach ($evaluationIds->chunk(1000) as $chunk) {
            Grade::query()->toBase()->whereIn('evaluation_id', $chunk->all())
                ->where('is_absent', false)->whereNotNull('score')
                ->get(['evaluation_id', 'student_id', 'score'])
                ->each(function ($g) use (&$scores) {
                    $scores[$g->evaluation_id][$g->student_id] = (float) $g->score;
                });
        }

        return $classrooms->mapWithKeys(function (Classroom $classroom) use ($term, $students, $subjects, $evaluations, $scores) {
            $scale = $classroom->cycle->gradingScale();
            $classStudents = $students->get($classroom->id, collect())->values();
            $classSubjects = $subjects->get($classroom->id, collect())
                ->sortBy(fn (ClassroomSubject $cs) => [$cs->subject->position, $cs->subject->name])
                ->values();
            $classEvaluations = $evaluations->get($classroom->id, collect())->values();
            $studentIds = array_flip($classStudents->pluck('id')->all());
            $classScores = [];
            foreach ($classEvaluations as $e) {
                // Seulement les élèves encore dans la classe.
                $classScores[$e->id] = array_intersect_key($scores[$e->id] ?? [], $studentIds);
            }

            $results = GradeCalculator::compute(
                $classStudents->pluck('id')->all(),
                $classSubjects->mapWithKeys(fn (ClassroomSubject $cs) => [$cs->subject_id => $cs->coefficient])->all(),
                $classEvaluations->map(fn (Evaluation $e) => ['id' => $e->id, 'subject_id' => $e->subject_id, 'kind' => $e->kind->value, 'scale' => $e->scale])->all(),
                $classScores,
                $scale,
                config('notes.weights'),
            );

            return [$classroom->id => new self($classroom, $term, $scale, $classStudents, $classSubjects, $classEvaluations, $results)];
        });
    }

    public function forStudent(int $studentId): ?array
    {
        return $this->results['students'][$studentId] ?? null;
    }

    public function appreciation(?float $average): ?string
    {
        return GradeCalculator::appreciation($average, $this->scale, config('notes.appreciations'));
    }

    public function mention(?float $average): ?string
    {
        return GradeCalculator::mention($average, $this->scale, config('notes.mentions'));
    }

    /** Notes attendues vs saisies sur l'ensemble des évaluations du trimestre. */
    public function progress(): array
    {
        $expected = $this->evaluations->count() * $this->students->count();
        $entered = (int) $this->evaluations->sum('entered_count');

        return ['entered' => min($entered, $expected), 'expected' => $expected];
    }

    /** Matières sans aucune composition saisie sur le trimestre. */
    public function subjectsWithoutComposition(): Collection
    {
        $withCompo = $this->evaluations->filter(fn (Evaluation $e) => $e->kind->value === 'composition' && $e->entered_count > 0)->pluck('subject_id');

        return $this->subjects->reject(fn (ClassroomSubject $cs) => $withCompo->contains($cs->subject_id));
    }
}
