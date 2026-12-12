<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BoardingStatus;
use App\Enums\FeeKind;
use App\Enums\Role;
use App\Enums\TransportDirection;
use App\Http\Controllers\Controller;
use App\Models\Fee;
use App\Models\Payment;
use App\Models\Student;
use App\Models\TransportBoarding;
use App\Models\TransportDriver;
use App\Models\TransportLine;
use App\Models\TransportStop;
use App\Models\TransportSubscription;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Transport\TransportCalendar;
use App\Services\Transport\TransportInvoicer;
use App\Services\Transport\TransportRegistry;
use App\Support\Fcfa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Transport scolaire côté école (direction et secrétariat) : lignes, arrêts, flotte, inscrits. */
class TransportController extends Controller
{
    public function index(): View
    {
        $today = Carbon::today();
        $lines = TransportLine::with(['vehicle', 'driver', 'attendant'])->withCount('stops')->orderBy('name')->get();
        $riders = TransportRegistry::ridersPerLine($today);
        $trips = TransportTrip::whereDate('date', $today->toDateString())
            ->withCount([
                'boardings as boarded_count' => fn ($q) => $q->where('status', BoardingStatus::Monte),
                'boardings as absent_count' => fn ($q) => $q->where('status', BoardingStatus::Absent),
            ])->get()->groupBy('transport_line_id');

        $period = $today->format('Y-m');
        $invoiced = (int) Fee::ofKind(FeeKind::Transport)->where('period', $period)->sum('amount');
        $collected = (int) Payment::whereHas('fee', fn ($q) => $q->ofKind(FeeKind::Transport)->where('period', $period))->sum('amount');

        $absentToday = TransportBoarding::where('status', BoardingStatus::Absent)
            ->whereIn('transport_trip_id', TransportTrip::whereDate('date', $today->toDateString())->select('id'))
            ->with(['student.classroom', 'trip.line'])->latest('updated_at')->limit(12)->get();

        return view('admin.transport.index', [
            'today' => $today,
            'isSchoolDay' => TransportCalendar::isSchoolDay($today),
            'lines' => $lines,
            'riders' => $riders,
            'trips' => $trips,
            'active' => array_sum($riders),
            'seats' => (int) $lines->where('is_active', true)->sum(fn ($l) => $l->capacity()),
            'invoiced' => $invoiced,
            'collected' => $collected,
            'absentToday' => $absentToday,
            'alerts' => $this->alerts($today, $lines, $riders),
            'vehicles' => TransportVehicle::where('is_active', true)->orderBy('name')->get(),
            'drivers' => TransportDriver::where('is_active', true)->orderBy('name')->get(),
            'attendants' => $this->attendants(),
            'prices' => config('transport.monthly_price'),
        ]);
    }

    public function storeLine(Request $request): RedirectResponse
    {
        $data = $this->validateLine($request);
        $line = new TransportLine($data);
        $line->attendant_id = $data['attendant_id'] ?? null;
        $line->save();

        return redirect()->route('admin.transport.lignes.show', $line)
            ->with('status', "Ligne « {$line->name} » créée. Ajoutez maintenant ses arrêts.");
    }

    public function line(TransportLine $line): View
    {
        $today = Carbon::today();
        $line->load(['vehicle', 'driver', 'attendant', 'stops']);
        $subs = TransportSubscription::onLine($line->id)->open($today)
            ->with('student.classroom')->get()->groupBy('transport_stop_id');
        $recentTrips = $line->trips()->with('recorder')
            ->withCount([
                'boardings as boarded_count' => fn ($q) => $q->where('status', BoardingStatus::Monte),
                'boardings as absent_count' => fn ($q) => $q->where('status', BoardingStatus::Absent),
            ])
            ->orderByDesc('date')->orderByDesc('period')->limit(10)->get();

        return view('admin.transport.ligne', [
            'line' => $line,
            'today' => $today,
            'subs' => $subs,
            'seatsTaken' => TransportRegistry::seatsTaken($line, $today),
            'recentTrips' => $recentTrips,
            'vehicles' => TransportVehicle::where('is_active', true)->orWhere('id', $line->vehicle_id)->orderBy('name')->get(),
            'drivers' => TransportDriver::where('is_active', true)->orWhere('id', $line->driver_id)->orderBy('name')->get(),
            'attendants' => $this->attendants(),
            'zones' => array_keys(config('transport.monthly_price')),
        ]);
    }

    public function updateLine(Request $request, TransportLine $line): RedirectResponse
    {
        $data = $this->validateLine($request, $line);
        $line->fill($data);
        $line->attendant_id = $data['attendant_id'] ?? null;
        $line->is_active = $request->boolean('is_active');
        $line->save();

        return back()->with('status', "Ligne « {$line->name} » enregistrée.");
    }

    /** Enregistre les arrêts d'une ligne : modifiés, ajoutés (lignes vides remplies) ou supprimés. */
    public function saveStops(Request $request, TransportLine $line): RedirectResponse
    {
        $zones = array_keys(config('transport.monthly_price'));
        $data = $request->validate([
            'stops' => ['required', 'array', 'max:40'],
            'stops.*.id' => ['nullable', 'integer'],
            'stops.*.name' => ['nullable', 'string', 'max:80'],
            'stops.*.landmark' => ['nullable', 'string', 'max:120'],
            'stops.*.morning_time' => ['nullable', 'date_format:H:i', 'required_with:stops.*.name'],
            'stops.*.evening_time' => ['nullable', 'date_format:H:i', 'required_with:stops.*.name'],
            'stops.*.zone' => ['nullable', 'integer', Rule::in($zones)],
            'stops.*.delete' => ['nullable', 'boolean'],
        ], [
            'stops.*.morning_time.required_with' => "Indiquez l'heure de passage du matin de chaque arrêt.",
            'stops.*.evening_time.required_with' => "Indiquez l'heure de dépôt du soir de chaque arrêt.",
        ], ['stops.*.name' => 'arrêt', 'stops.*.morning_time' => 'heure du matin', 'stops.*.evening_time' => 'heure du soir']);

        $existing = $line->stops()->withCount('subscriptions')->get()->keyBy('id');
        DB::transaction(function () use ($data, $line, $existing) {
            $position = 0;
            foreach ($data['stops'] as $row) {
                $stop = isset($row['id']) ? $existing->get((int) $row['id']) : null;
                if (isset($row['id']) && ! $stop) {
                    continue; // arrêt d'une autre ligne : ignoré
                }
                if ($stop && (! empty($row['delete']) || blank($row['name'] ?? null))) {
                    if ($stop->subscriptions_count > 0) {
                        throw ValidationException::withMessages(['stops' => "L'arrêt « {$stop->name} » a des élèves inscrits : changez-les d'arrêt avant de le supprimer."]);
                    }
                    $stop->delete();

                    continue;
                }
                if (blank($row['name'] ?? null)) {
                    continue;
                }
                $stop ??= new TransportStop(['transport_line_id' => $line->id]);
                $stop->fill([
                    'name' => trim($row['name']),
                    'landmark' => blank($row['landmark'] ?? null) ? null : trim($row['landmark']),
                    'morning_time' => $row['morning_time'],
                    'evening_time' => $row['evening_time'],
                    'zone' => (int) ($row['zone'] ?? 1),
                    'position' => ++$position,
                ]);
                $stop->save();
            }
        });

        return redirect()->route('admin.transport.lignes.show', $line)->with('status', 'Arrêts de la ligne enregistrés. Les parents voient les nouveaux horaires.');
    }

    public function subscriptions(Request $request): View
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'eleve' => ['nullable', 'string', 'max:80'],
            'ligne' => ['nullable', 'integer'],
        ]);
        $today = Carbon::today();

        $subs = TransportSubscription::query()->open($today)
            ->join('students', 'students.id', '=', 'transport_subscriptions.student_id')
            ->join('transport_stops', 'transport_stops.id', '=', 'transport_subscriptions.transport_stop_id')
            ->when($request->filled('ligne'), fn ($q) => $q->where('transport_stops.transport_line_id', $request->integer('ligne')))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $this->search($w, $request->string('q'))))
            ->select('transport_subscriptions.*')
            ->orderBy('transport_stops.transport_line_id')->orderBy('transport_stops.position')
            ->orderBy('students.last_name')->orderBy('students.first_name')
            ->with(['student.classroom', 'stop.line'])
            ->paginate(30)->withQueryString();

        $candidates = collect();
        if ($request->filled('eleve')) {
            $candidates = Student::query()->whereNotNull('classroom_id')
                ->whereDoesntHave('transportSubscriptions', fn ($q) => $q->open($today))
                ->where(fn ($w) => $this->search($w, $request->string('eleve')))
                ->with('classroom')->orderBy('last_name')->limit(8)->get();
        }

        $lines = TransportLine::where('is_active', true)->with(['stops', 'vehicle'])->orderBy('name')->get();

        return view('admin.transport.inscrits', [
            'subs' => $subs,
            'candidates' => $candidates,
            'today' => $today,
            'lines' => $lines,
            'allLines' => TransportLine::orderBy('name')->get(['id', 'name']),
            'riders' => TransportRegistry::ridersPerLine($today),
        ]);
    }

    public function subscribe(Request $request, TransportRegistry $registry): RedirectResponse
    {
        $today = Carbon::today();
        $data = $request->validate([
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'transport_stop_id' => ['required', 'integer', 'exists:transport_stops,id'],
            'direction' => ['required', Rule::enum(TransportDirection::class)],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->copy()->startOfMonth()->toDateString()],
        ], ['starts_on.after_or_equal' => 'Le transport ne peut pas démarrer avant le 1er du mois en cours.'],
            ['starts_on' => 'date de début', 'transport_stop_id' => 'arrêt', 'direction' => 'trajets']);

        $student = Student::findOrFail($data['student_id']);
        $stop = TransportStop::with('line')->findOrFail($data['transport_stop_id']);
        $sub = $registry->subscribe($student, $stop, TransportDirection::from($data['direction']), Carbon::parse($data['starts_on']), $request->user(), $today);

        return redirect()->route('admin.transport.inscrits')->with('status', sprintf(
            '%s est inscrit(e) au transport (%s, arrêt %s) à partir du %s. Forfait : %s FCFA par mois.',
            $student->full_name, $stop->line->name, $stop->name, $sub->starts_on->format('d/m/Y'),
            Fcfa::format(TransportInvoicer::priceFor($sub)),
        ));
    }

    public function stop(Request $request, TransportSubscription $subscription, TransportRegistry $registry): RedirectResponse
    {
        $data = $request->validate([
            'last_day' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.Carbon::today()->copy()->startOfMonth()->toDateString()],
        ], [], ['last_day' => 'dernier jour']);

        $subscription->load('student');
        $registry->stop($subscription, Carbon::parse($data['last_day']), $request->user());

        return back()->with('status', $subscription->exists
            ? "Transport de {$subscription->student->full_name} arrêté après le ".Carbon::parse($data['last_day'])->format('d/m/Y').'.'
            : "Inscription de {$subscription->student->full_name} annulée (elle n'avait pas commencé).");
    }

    public function fleet(): View
    {
        $today = Carbon::today();

        return view('admin.transport.vehicules', [
            'today' => $today,
            'vehicles' => TransportVehicle::with('lines')->orderByDesc('is_active')->orderBy('name')->get(),
            'drivers' => TransportDriver::with('lines')->orderByDesc('is_active')->orderBy('name')->get(),
        ]);
    }

    public function saveVehicle(Request $request, ?TransportVehicle $vehicle = null): RedirectResponse
    {
        $vehicle ??= new TransportVehicle;
        $data = $request->validate([
            'plate' => ['required', 'string', 'max:20', Rule::unique('transport_vehicles', 'plate')->ignore($vehicle->id)],
            'name' => ['required', 'string', 'max:80'],
            'capacity' => ['required', 'integer', 'min:1', 'max:120'],
            'insurance_expires_on' => ['nullable', 'date_format:Y-m-d'],
            'inspection_expires_on' => ['nullable', 'date_format:Y-m-d'],
        ], [], ['plate' => 'immatriculation', 'capacity' => 'nombre de places', 'insurance_expires_on' => 'fin d\'assurance', 'inspection_expires_on' => 'visite technique']);

        $vehicle->fill($data + ['is_active' => $vehicle->exists ? $request->boolean('is_active') : true]);
        $vehicle->plate = mb_strtoupper(trim($data['plate']));
        $vehicle->save();

        return redirect()->route('admin.transport.vehicules')->with('status', "Véhicule {$vehicle->plate} enregistré.");
    }

    public function saveDriver(Request $request, ?TransportDriver $driver = null): RedirectResponse
    {
        $driver ??= new TransportDriver;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9 +]{9,20}$/'],
            'license_expires_on' => ['nullable', 'date_format:Y-m-d'],
        ], ['phone.regex' => 'Numéro de téléphone invalide.'], ['name' => 'nom', 'phone' => 'téléphone', 'license_expires_on' => 'fin du permis']);

        $driver->fill($data + ['is_active' => $driver->exists ? $request->boolean('is_active') : true]);
        $driver->save();

        return redirect()->route('admin.transport.vehicules')->with('status', "Chauffeur {$driver->name} enregistré.");
    }

    /** @return list<array{level:string, text:string}> */
    private function alerts(Carbon $today, $lines, array $riders): array
    {
        $alerts = [];
        foreach (TransportVehicle::where('is_active', true)->get() as $v) {
            foreach ($v->documentWarnings($today) as $w) {
                $alerts[] = ['level' => $w['expired'] ? 'late' : 'wait', 'text' => "{$w['what']} du véhicule {$v->plate} ".($w['expired'] ? 'expirée depuis le ' : 'expire le ').$w['on']->format('d/m/Y')];
            }
        }
        foreach (TransportDriver::where('is_active', true)->get() as $d) {
            if ($w = $d->licenseWarning($today)) {
                $alerts[] = ['level' => $w['expired'] ? 'late' : 'wait', 'text' => "Permis de {$d->name} ".($w['expired'] ? 'expiré depuis le ' : 'expire le ').$w['on']->format('d/m/Y')];
            }
        }
        foreach ($lines->where('is_active', true) as $line) {
            $cap = $line->capacity();
            $n = $riders[$line->id] ?? 0;
            if (! $line->vehicle) {
                $alerts[] = ['level' => 'late', 'text' => "{$line->name} : aucun véhicule affecté"];
            } elseif ($cap > 0 && $n >= $cap) {
                $alerts[] = ['level' => 'wait', 'text' => "{$line->name} complète ({$n}/{$cap} places)"];
            }
            if (! $line->attendant_id) {
                $alerts[] = ['level' => 'wait', 'text' => "{$line->name} : pas d'accompagnateur pour pointer les élèves"];
            }
        }

        return $alerts;
    }

    private function attendants()
    {
        return User::where('role', Role::Accompagnateur)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    private function validateLine(Request $request, ?TransportLine $line = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('transport_lines', 'name')->ignore($line?->id)],
            'vehicle_id' => ['nullable', 'integer', 'exists:transport_vehicles,id'],
            'driver_id' => ['nullable', 'integer', 'exists:transport_drivers,id'],
            'attendant_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', Role::Accompagnateur->value)],
        ], [], ['name' => 'nom de la ligne', 'vehicle_id' => 'véhicule', 'driver_id' => 'chauffeur', 'attendant_id' => 'accompagnateur']);
    }

    private function search($query, string $term): void
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_substr(trim($term), 0, 40)).'%';
        $query->whereLike('students.first_name', $like)
            ->orWhereLike('students.last_name', $like)
            ->orWhereLike('students.matricule', $like);
    }
}
