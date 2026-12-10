<?php

namespace App\Http\Controllers\Parent;

use App\Enums\AbsenceReason;
use App\Enums\AttendanceStatus;
use App\Enums\JustificationStatus;
use App\Http\Controllers\Controller;
use App\Models\AbsenceJustification;
use App\Models\AttendanceRecord;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Absences et retards des enfants du parent connecté, avec justification en ligne. */
class AbsenceController extends Controller
{
    public function index(Request $request): View
    {
        $children = Student::query()
            ->visibleTo($request->user())
            ->with([
                'classroom',
                'attendanceRecords' => fn ($q) => $q->where('status', '!=', AttendanceStatus::Present)
                    ->with('justification')->orderByDesc('date')->limit(60),
            ])
            ->orderBy('first_name')
            ->get();

        return view('parent.absences', ['children' => $children, 'reasons' => AbsenceReason::cases()]);
    }

    public function justify(Request $request, AttendanceRecord $record): RedirectResponse
    {
        $record->load('justification', 'student');
        $this->authorize('justify', $record);
        $data = $request->validate([
            'reason' => ['required', Rule::enum(AbsenceReason::class)],
            'comment' => ['nullable', 'string', 'max:500'],
        ], [], ['reason' => 'motif', 'comment' => 'commentaire']);

        // Un justificatif refusé peut être complété : il repart en examen.
        $justification = $record->justification ?? new AbsenceJustification;
        $justification->fill($data);
        $justification->attendance_record_id = $record->id;
        $justification->status = JustificationStatus::EnAttente;
        $justification->submitted_by = $request->user()->id;
        $justification->reviewed_by = null;
        $justification->reviewed_at = null;
        $justification->save();

        return redirect()->route('parent.absences.index')
            ->with('status', "Justificatif envoyé pour {$record->student->first_name} ({$record->date->format('d/m')}). L'école va l'examiner.");
    }
}
