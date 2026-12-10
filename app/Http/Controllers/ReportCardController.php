<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\ResultsController;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermValidation;
use App\Services\Grades\ReportCardPdf;
use App\Services\Grades\TermResults;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Bulletin d'un élève (parent : son enfant, une fois validé ; direction et secrétariat). */
class ReportCardController extends Controller
{
    public function __invoke(Term $term, Student $student): Response
    {
        $this->authorize('downloadReportCard', [$term, $student]);
        $classroom = Classroom::find($student->classroom_id);
        abort_if(! $classroom || $classroom->school_year_id !== $term->school_year_id, 404);

        $results = TermResults::for($classroom, $term);
        $validation = TermValidation::where('term_id', $term->id)->where('classroom_id', $classroom->id)->first();

        return ResultsController::pdf(
            ReportCardPdf::render($results, [$student], $validation),
            'bulletin-'.Str::slug($student->first_name.' '.$student->last_name).'-T'.$term->number.'.pdf'
        );
    }
}
