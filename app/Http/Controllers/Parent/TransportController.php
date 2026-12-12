<?php

namespace App\Http\Controllers\Parent;

use App\Enums\FeeKind;
use App\Enums\TransportDirection;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Models\TransportLine;
use App\Models\TransportStop;
use App\Models\TransportTrip;
use App\Services\Transport\TransportCalendar;
use App\Services\Transport\TransportInvoicer;
use App\Services\Transport\TransportRegistry;
use App\Support\Fcfa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Transport côté parent : ligne et horaires, montée dans le bus du jour, retards, inscription. */
class TransportController extends Controller
{
    public function index(Request $request, TransportRegistry $registry): View
    {
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth();

        $children = Student::query()->visibleTo($request->user())
            ->with([
                'classroom',
                'transportSubscriptions' => fn ($q) => $q->open($today)->orderBy('starts_on')->with('stop.line.vehicle', 'stop.line.driver'),
                'transportBoardings' => fn ($q) => $q->whereIn('transport_trip_id', TransportTrip::whereDate('date', '>=', $monthStart->toDateString())->select('id'))->with('trip'),
                'fees' => fn ($q) => $q->ofKind(FeeKind::Transport)->where('period', $today->format('Y-m'))->withSum('payments', 'amount'),
            ])
            ->orderBy('first_name')->get();

        // Retards annoncés aujourd'hui sur les lignes des enfants.
        $lineIds = $children->flatMap(fn ($c) => $c->transportSubscriptions->map(fn ($s) => $s->stop->transport_line_id))->unique();
        $delays = TransportTrip::whereIn('transport_line_id', $lineIds)->whereDate('date', $today->toDateString())
            ->whereNotNull('delay_notified_at')->get()->groupBy('transport_line_id');

        $lines = TransportLine::where('is_active', true)->with(['stops', 'vehicle'])->orderBy('name')->get();

        return view('parent.transport', [
            'today' => $today,
            'children' => $children,
            'delays' => $delays,
            'lines' => $lines,
            'riders' => TransportRegistry::ridersPerLine($registry->parentEffectiveDate($today)),
            'effective' => $registry->parentEffectiveDate($today),
            'schoolDaysSoFar' => TransportCalendar::countSchoolDays($monthStart, $today),
            'isSchoolDay' => TransportCalendar::isSchoolDay($today),
        ]);
    }

    public function subscribe(Request $request, Student $student, TransportRegistry $registry): RedirectResponse
    {
        $this->ensureOwnChild($request, $student);
        $data = $request->validate([
            'transport_stop_id' => ['required', 'integer', Rule::exists('transport_stops', 'id')],
            'direction' => ['required', Rule::enum(TransportDirection::class)],
        ], [], ['transport_stop_id' => 'arrêt', 'direction' => 'trajets']);

        $today = Carbon::today();
        $starts = $registry->parentEffectiveDate($today);
        $stop = TransportStop::with('line')->findOrFail($data['transport_stop_id']);
        $sub = $registry->subscribe($student, $stop, TransportDirection::from($data['direction']), $starts, $request->user(), $today);

        return redirect()->route('parent.transport.index')->with('status', sprintf(
            '%s est inscrit(e) au transport (%s, arrêt %s) à partir du %s. Forfait : %s FCFA par mois.',
            $student->first_name, $stop->line->name, $stop->name,
            $starts->locale('fr')->isoFormat('D MMMM'), Fcfa::format(TransportInvoicer::priceFor($sub)),
        ));
    }

    public function stop(Request $request, Student $student, TransportRegistry $registry): RedirectResponse
    {
        $this->ensureOwnChild($request, $student);
        $today = Carbon::today();
        $sub = $registry->openSubscription($student, $today);
        abort_unless($sub, 404);

        $lastDay = $registry->parentEffectiveDate($today)->subDay();
        $registry->stop($sub, $lastDay, $request->user());

        return redirect()->route('parent.transport.index')->with('status', $sub->exists
            ? "Le transport de {$student->first_name} s'arrêtera après le ".$lastDay->locale('fr')->isoFormat('D MMMM').'.'
            : "L'inscription de {$student->first_name} au transport est annulée.");
    }

    /** Un parent n'agit que sur ses propres enfants (404 sinon, pour ne rien révéler). */
    private function ensureOwnChild(Request $request, Student $student): void
    {
        abort_unless(Student::visibleTo($request->user())->whereKey($student->id)->exists(), 404);
    }
}
