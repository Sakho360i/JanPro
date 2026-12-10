<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Grades\ParentGrades;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Onglet « Notes » du parent : notes du trimestre et bulletins de ses enfants. */
class GradeController extends Controller
{
    public function __invoke(Request $request, ?Student $student = null): View
    {
        $children = Student::visibleTo($request->user())->with('classroom')->orderBy('first_name')->get();
        if ($student) {
            $this->authorize('view', $student); // parent : uniquement ses enfants
        }
        $child = $student ?? $children->first();

        return view('parent.notes', [
            'children' => $children,
            'child' => $child,
            'summary' => $child ? ParentGrades::for($child) : null,
        ]);
    }
}
