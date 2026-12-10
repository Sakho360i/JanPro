<?php

namespace App\Http\Controllers;

use App\Models\Student;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Student::class);

        $search = trim((string) $request->query('q', ''));

        $students = Student::query()
            ->visibleTo($request->user())
            ->with('classroom')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('last_name', 'like', "%{$search}%")
                ->orWhere('first_name', 'like', "%{$search}%")
                ->orWhere('matricule', 'like', "%{$search}%")))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        return view('students.index', compact('students', 'search'));
    }

    public function show(Request $request, Student $student): View
    {
        $this->authorize('view', $student);

        $student->load('classroom');
        $sensitive = $request->user()->can('viewSensitive', $student);

        if ($sensitive) {
            $student->load(['guardians', 'fees' => fn ($q) => $q->withSum('payments', 'amount')->orderByDesc('period')]);
        }

        return view('students.show', compact('student', 'sensitive'));
    }
}
