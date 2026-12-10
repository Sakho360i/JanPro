<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fee;
use App\Services\ReminderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Relances manuelles. Simulées : on journalise, aucun SMS n'est envoyé. */
class ReminderController extends Controller
{
    public function store(Request $request, Fee $fee, ReminderService $reminders): RedirectResponse
    {
        $this->authorize('remind', $fee);

        $name = $fee->student->full_name;
        if (! $reminders->remind($fee, $request->user())) {
            return back()->with('status', "Aucun tuteur joignable pour {$name} : relance impossible.");
        }

        return back()->with('status', "Relance enregistrée pour {$name} (simulation, aucun SMS envoyé).");
    }

    /** « Relancer les N retards » : une relance par élève en retard. */
    public function bulk(Request $request, ReminderService $reminders): RedirectResponse
    {
        $this->authorize('collect', Fee::class);
        $today = Carbon::today();

        // Plus ancienne mensualité échue de chaque élève en retard.
        $fees = Fee::query()->overdue($today)->withSum('payments', 'amount')
            ->orderBy('due_on')->orderBy('id')->get()->unique('student_id');

        $result = $reminders->remindMany($fees, $request->user(), $today);

        $msg = "{$result['sent']} relance(s) SMS enregistrée(s) (simulation, aucun SMS envoyé).";
        if ($result['skipped'] > 0) {
            $msg .= " {$result['skipped']} ignorée(s) : déjà relancé(s) aujourd'hui ou sans tuteur joignable.";
        }

        return back()->with('status', $msg);
    }
}
