<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Relance d'une famille. Simulée : on trace la relance, aucun SMS n'est envoyé. */
class ReminderController extends Controller
{
    public function store(Request $request, Fee $fee): RedirectResponse
    {
        $this->authorize('remind', $fee);

        $reminder = $fee->reminders()->make(['channel' => 'sms']);
        $reminder->sent_by = $request->user()->id;
        $reminder->save();

        return back()->with('status', "Relance enregistrée pour {$fee->student->full_name} (simulation, aucun SMS envoyé).");
    }
}
