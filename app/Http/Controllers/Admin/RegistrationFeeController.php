<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EnrolmentType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\RegistrationFee;
use App\Models\SchoolYear;
use App\Services\Enrolment\SchoolYears;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Grille des frais d'inscription et de réinscription, par année et par niveau.
 * Le secrétariat la consulte ; seule la direction la modifie.
 */
class RegistrationFeeController extends Controller
{
    public function edit(Request $request, SchoolYears $years): View
    {
        $open = $years->open();
        $year = $request->filled('annee') ? $open->firstWhere('id', (int) $request->input('annee')) : ($years->next() ?? SchoolYear::current());
        abort_unless($year, 404);

        $rows = RegistrationFee::where('school_year_id', $year->id)->get()->keyBy('level');
        $levels = $year->classrooms()->pluck('level')->unique();
        $levels = collect($years->levels())->filter(fn ($l) => $levels->contains($l))->values();

        return view('admin.inscriptions.fees', [
            'year' => $year,
            'years' => $open,
            'rows' => $levels->map(fn (string $level) => [
                'level' => $level,
                'new' => $rows[$level]->new_amount ?? RegistrationFee::amountFor($year->id, null, EnrolmentType::Nouvelle),
                'reenrolment' => $rows[$level]->reenrolment_amount ?? RegistrationFee::amountFor($year->id, null, EnrolmentType::Reinscription),
                'set' => isset($rows[$level]),
            ]),
            'canEdit' => $request->user()->hasRole(Role::Admin),
        ]);
    }

    public function update(Request $request, SchoolYears $years): RedirectResponse
    {
        abort_unless($request->user()->hasRole(Role::Admin), 403);
        $data = $request->validate([
            'annee' => ['required', 'integer', Rule::in($years->open()->pluck('id')->all())],
            'fees' => ['required', 'array'],
            'fees.*.new' => ['required', 'integer', 'min:0', 'max:5000000'],
            'fees.*.reenrolment' => ['required', 'integer', 'min:0', 'max:5000000'],
        ], [], ['fees.*.new' => 'montant', 'fees.*.reenrolment' => 'montant']);

        $levels = $years->levels();
        DB::transaction(function () use ($data, $levels) {
            foreach ($data['fees'] as $level => $amounts) {
                if (! in_array($level, $levels, true)) {
                    continue;
                }
                RegistrationFee::updateOrCreate(
                    ['school_year_id' => $data['annee'], 'level' => $level],
                    ['new_amount' => $amounts['new'], 'reenrolment_amount' => $amounts['reenrolment']],
                );
            }
        });

        return redirect()->route('admin.registration-fees.edit', ['annee' => $data['annee']])
            ->with('status', "Frais d'inscription enregistrés. Ils s'appliquent aux prochains dossiers validés.");
    }
}
