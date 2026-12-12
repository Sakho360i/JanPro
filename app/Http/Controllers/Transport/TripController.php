<?php

namespace App\Http\Controllers\Transport;

use App\Enums\BoardingStatus;
use App\Enums\TripPeriod;
use App\Http\Controllers\Controller;
use App\Models\TransportLine;
use App\Models\TransportTrip;
use App\Services\Transport\TransportCalendar;
use App\Services\Transport\TripRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pointage dans le bus (appli mobile de l'accompagnateur), utilisable hors-ligne :
 * même file d'envoi que l'appel en classe (public/js/appel.js).
 */
class TripController extends Controller
{
    public function index(Request $request): View
    {
        $today = Carbon::today();
        $lines = TransportLine::manageableBy($request->user())->where('is_active', true)
            ->with(['vehicle', 'driver'])->orderBy('name')->get();
        $trips = TransportTrip::whereIn('transport_line_id', $lines->pluck('id'))->whereDate('date', $today->toDateString())
            ->withCount([
                'boardings as boarded_count' => fn ($q) => $q->where('status', BoardingStatus::Monte),
                'boardings as absent_count' => fn ($q) => $q->where('status', BoardingStatus::Absent),
            ])->get()->groupBy('transport_line_id');

        return view('transport.index', [
            'today' => $today,
            'lines' => $lines,
            'trips' => $trips,
            'isSchoolDay' => TransportCalendar::isSchoolDay($today),
            'current' => TransportCalendar::currentPeriod(Carbon::now()),
        ]);
    }

    public function show(Request $request, TransportLine $line, TripPeriod $period): View
    {
        abort_unless($line->isManageableBy($request->user()), 404);
        $today = Carbon::today();
        $riders = TripRecorder::riders($line, $today, $period);
        $trip = TransportTrip::where('transport_line_id', $line->id)->whereDate('date', $today->toDateString())
            ->where('period', $period->value)->first();
        $boardings = $trip ? $trip->boardings()->get(['student_id', 'status', 'parent_notified_at'])->keyBy('student_id') : collect();

        return view('transport.show', [
            'line' => $line->load(['vehicle', 'driver']),
            'period' => $period,
            'today' => $today,
            'riders' => $riders,
            'trip' => $trip,
            'boardings' => $boardings,
            'otherPeriod' => $period === TripPeriod::Matin ? TripPeriod::Soir : TripPeriod::Matin,
        ]);
    }

    public function store(Request $request, TransportLine $line, TripPeriod $period, TripRecorder $recorder): JsonResponse|RedirectResponse
    {
        abort_unless($line->isManageableBy($request->user()), 404);
        $today = Carbon::today();
        $maxDays = (int) config('transport.max_offline_days');
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(),
                'after_or_equal:'.$today->copy()->subDays($maxDays)->toDateString()],
            'statuses' => ['required', 'array', 'min:1', 'max:200'],
            'statuses.*' => ['required', Rule::enum(BoardingStatus::class)],
            'client_uuid' => ['nullable', 'uuid'],
            'taken_at' => ['nullable', 'date'],
        ], [
            'date.after_or_equal' => "Ce pointage est trop ancien pour être envoyé (plus de {$maxDays} jours).",
            'date.before_or_equal' => 'La date du pointage est dans le futur : vérifiez l\'heure du téléphone.',
        ]);

        $result = $recorder->record(
            $line, $period, Carbon::parse($data['date']), $data['statuses'], $request->user(),
            $data['client_uuid'] ?? null,
            isset($data['taken_at']) ? Carbon::parse($data['taken_at'])->setTimezone(config('app.timezone')) : null,
        );

        $message = sprintf(
            '%s, %s : %d %s, %d %s. %s',
            $line->name, mb_strtolower($period->label()),
            $result['boarded'], $result['boarded'] > 1 ? 'montés' : 'monté',
            $result['absent'], $result['absent'] > 1 ? 'absents' : 'absent',
            match (true) {
                $result['replayed'] => 'Ce pointage avait déjà été reçu.',
                $result['notified'] === 0 => 'Aucun nouveau parent à prévenir.',
                default => $result['notified'].' '.($result['notified'] > 1 ? 'parents prévenus' : 'parent prévenu').' par SMS.',
            },
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => $message] + collect($result)->except('trip')->all());
        }

        return redirect()->route('transport.accueil')->with('status', $message);
    }

    public function delay(Request $request, TransportLine $line, TripPeriod $period, TripRecorder $recorder): RedirectResponse
    {
        abort_unless($line->isManageableBy($request->user()), 404);
        $data = $request->validate(['minutes' => ['required', 'integer', 'min:5', 'max:180']], [], ['minutes' => 'retard']);

        $sent = $recorder->alertDelay($line, Carbon::today(), $period, (int) $data['minutes'], $request->user());

        return redirect()->route('transport.trajet', [$line, $period])
            ->with('status', "Retard de {$data['minutes']} min signalé : {$sent} famille(s) prévenue(s) par SMS.");
    }
}
