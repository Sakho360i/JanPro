<?php

namespace App\Http\Controllers\Parent;

use App\Enums\FeeKind;
use App\Http\Controllers\Controller;
use App\Models\Student;
use App\Services\Canteen\CanteenCalendar;
use App\Services\Canteen\CanteenInvoicer;
use App\Services\Canteen\CanteenRegistry;
use App\Support\Fcfa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/** Cantine côté parent : menus de la semaine, repas pris, inscription et arrêt. */
class CanteenController extends Controller
{
    public function index(Request $request, CanteenRegistry $registry): View
    {
        $today = Carbon::today();
        $monday = CanteenCalendar::weekStart($today);

        $children = Student::query()
            ->visibleTo($request->user())
            ->with([
                'classroom',
                'canteenSubscriptions' => fn ($q) => $q->open($today)->orderBy('starts_on'),
                'canteenMeals' => fn ($q) => $q->whereDate('date', '>=', $today->copy()->startOfMonth()->toDateString())->whereDate('date', '<=', $today->toDateString())->orderBy('date'),
                'fees' => fn ($q) => $q->ofKind(FeeKind::Cantine)->where('period', $today->format('Y-m'))->withSum('payments', 'amount'),
            ])
            ->orderBy('first_name')
            ->get();

        return view('parent.cantine', [
            'today' => $today,
            'days' => CanteenCalendar::serviceDays($monday),
            'menus' => CanteenCalendar::menus($monday),
            'children' => $children,
            'effective' => $registry->parentEffectiveDate($today),
            'serviceDaysSoFar' => CanteenCalendar::countServiceDays($today->copy()->startOfMonth(), $today),
        ]);
    }

    public function subscribe(Request $request, Student $student, CanteenRegistry $registry): RedirectResponse
    {
        $this->ensureOwnChild($request, $student);
        $data = $request->validate(['allergies' => ['nullable', 'string', 'max:255']], [], ['allergies' => 'allergies']);
        $today = Carbon::today();
        $starts = $registry->parentEffectiveDate($today);
        $student->load('classroom');
        $registry->subscribe($student, $starts, $data['allergies'] ?? null, $request->user(), $today);

        return redirect()->route('parent.cantine.index')->with('status', sprintf(
            '%s est inscrit(e) à la cantine à partir du %s. Forfait : %s FCFA par mois.',
            $student->first_name,
            $starts->locale('fr')->isoFormat('D MMMM'),
            Fcfa::format(CanteenInvoicer::priceFor($student)),
        ));
    }

    public function stop(Request $request, Student $student, CanteenRegistry $registry): RedirectResponse
    {
        $this->ensureOwnChild($request, $student);
        $today = Carbon::today();
        $sub = $registry->openSubscription($student, $today);
        abort_unless($sub, 404);

        $lastDay = $registry->parentEffectiveDate($today)->subDay();
        $registry->stop($sub, $lastDay, $request->user());

        return redirect()->route('parent.cantine.index')->with('status', $sub->exists
            ? "La cantine de {$student->first_name} s'arrêtera après le ".$lastDay->locale('fr')->isoFormat('D MMMM').'.'
            : "L'inscription de {$student->first_name} à la cantine est annulée.");
    }

    public function updateAllergies(Request $request, Student $student, CanteenRegistry $registry): RedirectResponse
    {
        $this->ensureOwnChild($request, $student);
        $data = $request->validate(['allergies' => ['nullable', 'string', 'max:255']], [], ['allergies' => 'allergies']);
        $sub = $registry->openSubscription($student, Carbon::today());
        abort_unless($sub, 404);
        $registry->updateAllergies($sub, $data['allergies'] ?? null);

        return redirect()->route('parent.cantine.index')->with('status', "Allergies de {$student->first_name} transmises à la cantine.");
    }

    /** Un parent n'agit que sur ses propres enfants (404 sinon, pour ne rien révéler). */
    private function ensureOwnChild(Request $request, Student $student): void
    {
        abort_unless(Student::visibleTo($request->user())->whereKey($student->id)->exists(), 404);
    }
}
