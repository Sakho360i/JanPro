<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\SchoolYear;
use App\Models\Term;
use App\Models\TermValidation;
use App\Services\Grades\ReportCardPdf;
use App\Services\Grades\TermResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Notes et bulletins côté direction : suivi, moyennes et rangs, validation, PDF. */
class ResultsController extends Controller
{
    public function index(Request $request): View
    {
        $terms = Term::where('school_year_id', SchoolYear::current()?->id)->orderBy('number')->get();
        $term = $terms->firstWhere('id', (int) $request->query('trimestre')) ?? Term::current();
        abort_if(! $term, 404);
        $this->authorize('viewResults', $term);

        $classrooms = Classroom::where('school_year_id', $term->school_year_id)->orderBy('id')->get();
        $validations = TermValidation::where('term_id', $term->id)->get()->keyBy('classroom_id');
        $all = TermResults::forMany($classrooms, $term);
        $rows = $classrooms->map(fn (Classroom $c) => [
            'classroom' => $c,
            'results' => $results = $all[$c->id],
            'progress' => $results->progress(),
            'validation' => $validations->get($c->id),
        ]);

        return view('admin.notes.index', compact('terms', 'term', 'rows'));
    }

    public function show(Classroom $classroom, Term $term): View
    {
        $this->authorize('viewResults', $term);
        abort_unless($classroom->school_year_id === $term->school_year_id, 404);

        $results = TermResults::for($classroom, $term);
        $validation = TermValidation::with('validator')->where('term_id', $term->id)->where('classroom_id', $classroom->id)->first();
        $order = $results->students->sortBy(fn ($s) => $results->forStudent($s->id)['rank'] ?? PHP_INT_MAX)->values();

        return view('admin.notes.show', compact('classroom', 'term', 'results', 'validation', 'order'));
    }

    public function validateResults(Request $request, Classroom $classroom, Term $term): RedirectResponse
    {
        $this->authorize('validateResults', $term);
        abort_unless($classroom->school_year_id === $term->school_year_id, 404);

        $validation = TermValidation::firstOrNew(['classroom_id' => $classroom->id, 'term_id' => $term->id]);
        if (! $validation->exists) {
            $validation->validated_by = $request->user()->id;
            $validation->validated_at = now();
            $validation->save();
        }

        return back()->with('status', "Résultats de la {$classroom->name} validés : les notes sont verrouillées et les bulletins visibles des parents.");
    }

    public function reopen(Classroom $classroom, Term $term): RedirectResponse
    {
        $this->authorize('validateResults', $term);
        TermValidation::where('classroom_id', $classroom->id)->where('term_id', $term->id)->delete();

        return back()->with('status', "Résultats de la {$classroom->name} rouverts : les enseignants peuvent corriger les notes, les bulletins ne sont plus visibles des parents.");
    }

    /** Bulletins de toute la classe en un seul PDF (une page par élève). */
    public function reportCards(Classroom $classroom, Term $term): Response
    {
        $this->authorize('viewResults', $term);
        abort_unless($classroom->school_year_id === $term->school_year_id, 404);

        $results = TermResults::for($classroom, $term);
        $validation = TermValidation::where('term_id', $term->id)->where('classroom_id', $classroom->id)->first();
        $pdf = ReportCardPdf::render($results, $results->students, $validation);

        return self::pdf($pdf, 'bulletins-'.Str::slug($classroom->name).'-T'.$term->number.($validation ? '' : '-provisoire').'.pdf');
    }

    public static function pdf(string $content, string $filename): Response
    {
        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }
}
