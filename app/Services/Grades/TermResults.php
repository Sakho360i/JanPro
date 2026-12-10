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
        $scale = $classroom->cycle->gradingScale();
        $students = Student::where('classroom_id', $classroom->id)->orderBy('last_name')->orderBy('first_name')->get();
        $subjects = ClassroomSubject::with(['subject', 'teacher'])
            ->where('classroom_id', $classroom->id)
            ->get()
            ->sortBy(fn (ClassroomSubject $cs) => [$cs->subject->position, $cs->subject->name])
            ->values();
        $evaluations = Evaluation::where('classroom_id', $classroom->id)->where('term_id', $term->id)
            ->withCount(['grades as entered_count' => fn ($q) => $q->where(fn ($q) => $q->whereNotNull('score')->orWhere('is_absent', true))])
            ->orderBy('held_on')->get();

        $scores = [];
        Grade::whereIn('evaluation_id', $evaluations->pluck('id'))
            ->whereIn('student_id', $students->pluck('id'))
            ->get(['evaluation_id', 'student_id', 'score', 'is_absent'])
            ->each(function (Grade $g) use (&$scores) {
                if (! $g->is_absent && $g->score !== null) {
                    $scores[$g->evaluation_id][$g->student_id] = $g->score;
                }
            });

        $results = GradeCalculator::compute(
            $students->pluck('id')->all(),
            $subjects->mapWithKeys(fn (ClassroomSubject $cs) => [$cs->subject_id => $cs->coefficient])->all(),
            $evaluations->map(fn (Evaluation $e) => ['id' => $e->id, 'subject_id' => $e->subject_id, 'kind' => $e->kind->value, 'scale' => $e->scale])->all(),
            $scores,
            $scale,
            config('notes.weights'),
        );

        return new self($classroom, $term, $scale, $students, $subjects, $evaluations, $results);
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
