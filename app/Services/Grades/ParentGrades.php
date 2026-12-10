<?php

namespace App\Services\Grades;

use App\Models\Grade;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermValidation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ce que le parent voit des notes d'UN enfant (l'appelant a déjà vérifié
 * que l'enfant est le sien) : dernières notes et état des bulletins.
 */
class ParentGrades
{
    public function __construct(
        public readonly Student $student,
        public readonly ?Term $term,
        /** @var Collection<int, Grade> */
        public readonly Collection $grades,
        /** @var list<array{term: Term, validated: bool, available_on: ?Carbon}> */
        public readonly array $reportCards,
    ) {}

    public static function for(Student $student, ?int $limit = null): self
    {
        $term = Term::current();
        $grades = Grade::query()
            ->where('student_id', $student->id)
            ->whereHas('evaluation', fn ($q) => $q->where('term_id', $term?->id))
            ->with('evaluation.subject')
            ->join('evaluations', 'evaluations.id', '=', 'grades.evaluation_id')
            ->orderByDesc('evaluations.held_on')->orderByDesc('grades.id')
            ->select('grades.*')
            ->when($limit, fn ($q) => $q->limit($limit))
            ->get();

        $reportCards = [];
        $year = SchoolYear::current();
        if ($year && $student->classroom_id) {
            $validated = TermValidation::where('classroom_id', $student->classroom_id)->pluck('term_id')->flip();
            $today = Carbon::today();
            foreach (Term::where('school_year_id', $year->id)->orderBy('number')->get() as $t) {
                if ($t->starts_on->gt($today)) {
                    continue;
                }
                $reportCards[] = ['term' => $t, 'validated' => isset($validated[$t->id]), 'available_on' => $t->report_cards_on];
            }
        }

        return new self($student, $term, $grades, $reportCards);
    }

    /** Bulletin le plus récent (validé ou annoncé), pour l'accueil. */
    public function latestReportCard(): ?array
    {
        return $this->reportCards ? $this->reportCards[array_key_last($this->reportCards)] : null;
    }
}
