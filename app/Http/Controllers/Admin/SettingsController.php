<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Classroom;
use App\Models\SchoolYear;
use App\Models\TimetableSlot;
use App\Services\Settings\SchoolSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

/**
 * Page « Réglages de l'école » : tarifs, horaires et règles de chaque module.
 * Le secrétariat consulte ; seule la direction modifie.
 */
class SettingsController extends Controller
{
    public const TITLES = [
        'ecole' => "L'école",
        'scolarite' => 'Scolarité et relances',
        'cantine' => 'Cantine',
        'horaires' => 'Horaires',
        'notes' => 'Notes et bulletins',
        'messages' => 'Messages et SMS',
        'cahier' => 'Cahier de textes',
        'inscriptions' => 'Inscriptions',
    ];

    public function edit(Request $request, SchoolSettings $settings): View
    {
        return view('admin.reglages', [
            'v' => $settings->values(),
            'defaults' => $settings->defaults(),
            'settings' => $settings,
            'titles' => self::TITLES,
            'tuition' => $this->tuitionByLevel(),
            'canEdit' => $request->user()->hasRole(Role::Admin),
        ]);
    }

    public function update(Request $request, string $section, SchoolSettings $settings): RedirectResponse
    {
        abort_unless($request->user()->hasRole(Role::Admin), 403);
        abort_unless(isset(SchoolSettings::SECTIONS[$section]), 404);

        $values = $this->{'validate'.ucfirst($section)}($request);

        DB::transaction(function () use ($settings, $section, $values, $request) {
            if ($section === 'scolarite') {
                $this->saveTuition($values['tuition'] ?? []);
                unset($values['tuition']);
            }
            $settings->save($section, $values, $request->user());
        });

        return redirect()->to(route('admin.reglages.edit').'#'.$section)
            ->with('status', self::TITLES[$section].' : réglages enregistrés.');
    }

    public function reset(Request $request, string $section, SchoolSettings $settings): RedirectResponse
    {
        abort_unless($request->user()->hasRole(Role::Admin), 403);
        abort_unless(isset(SchoolSettings::SECTIONS[$section]), 404);
        $settings->reset($section);

        return redirect()->to(route('admin.reglages.edit').'#'.$section)
            ->with('status', self::TITLES[$section].' : valeurs par défaut rétablies.');
    }

    private function validateEcole(Request $request): array
    {
        $d = $request->validate([
            'school_name' => ['required', 'string', 'max:60'],
            'school_city' => ['required', 'string', 'max:40'],
            // Sans accent : un seul « é » ferait passer chaque SMS de 160 à 70 caractères.
            'sms_signature' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9 .\'-]+$/'],
        ], ['sms_signature.regex' => 'La signature des SMS ne doit contenir ni accent ni caractère spécial.'],
            ['school_name' => "nom de l'école", 'school_city' => 'ville', 'sms_signature' => 'signature des SMS']);

        return ['school.name' => trim($d['school_name']), 'school.city' => trim($d['school_city']), 'school.sms_signature' => trim($d['sms_signature'])];
    }

    private function validateScolarite(Request $request): array
    {
        $levels = $this->tuitionByLevel()->keys()->all();
        $d = $request->validate([
            'due_day' => ['required', 'integer', 'between:1,28'],
            'first_offset' => ['required', 'integer', 'between:1,30'],
            'second_offset' => ['required', 'integer', 'gt:first_offset', 'max:45'],
            'send_at' => ['required', 'date_format:H:i'],
            'tuition' => ['array'],
            'tuition.*' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], ['second_offset.gt' => 'La deuxième relance doit venir après la première.'],
            ['due_day' => "jour d'échéance", 'first_offset' => 'première relance', 'second_offset' => 'deuxième relance',
                'send_at' => "heure d'envoi", 'tuition.*' => 'mensualité']);

        return [
            'fees.due_day' => (int) $d['due_day'],
            'reminders.first_offset' => (int) $d['first_offset'],
            'reminders.second_offset' => (int) $d['second_offset'],
            'reminders.send_at' => $d['send_at'],
            'tuition' => collect($d['tuition'] ?? [])->only($levels)->map(fn ($a) => (int) $a)->all(),
        ];
    }

    private function validateCantine(Request $request): array
    {
        $d = $request->validate([
            'price' => ['required', 'array'],
            'price.elementaire' => ['required', 'integer', 'min:0', 'max:500000'],
            'price.college' => ['required', 'integer', 'min:0', 'max:500000'],
            'price.lycee' => ['required', 'integer', 'min:0', 'max:500000'],
        ], [], ['price.*' => 'forfait']);

        return collect($d['price'])->mapWithKeys(fn ($v, $cycle) => ["canteen.price.$cycle" => (int) $v])->all();
    }

    private function validateHoraires(Request $request): array
    {
        $periods = array_keys(config('emplois.periods'));
        $rules = ['saturday' => ['required', Rule::in(['facultatif', 'ferme'])], 'wednesday_off' => ['boolean']];
        foreach ($periods as $n) {
            $rules["periods.$n.start"] = ['required', 'date_format:H:i'];
            $rules["periods.$n.end"] = ['required', 'date_format:H:i'];
        }

        $validator = validator($request->all(), $rules, [], ['periods.*.start' => 'début', 'periods.*.end' => 'fin', 'saturday' => 'samedi']);
        $validator->after(function (Validator $v) use ($request, $periods) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $previousEnd = null;
            foreach ($periods as $i => $n) {
                [$start, $end] = [$request->input("periods.$n.start"), $request->input("periods.$n.end")];
                if ($start >= $end) {
                    $v->errors()->add("periods.$n.end", 'Créneau '.($i + 1).' : la fin doit être après le début.');
                } elseif ($previousEnd !== null && $start < $previousEnd) {
                    $v->errors()->add("periods.$n.start", 'Créneau '.($i + 1).' : il commence avant la fin du créneau précédent.');
                }
                $previousEnd = $end;
            }
            if ($request->input('saturday') === 'ferme') {
                $count = TimetableSlot::where('weekday', 6)->where('school_year_id', SchoolYear::current()?->id)->count();
                if ($count > 0) {
                    $v->errors()->add('saturday', "Impossible de fermer le samedi : {$count} séance(s) y sont placées dans les emplois du temps. Déplacez-les d'abord.");
                }
            }
        });
        $d = $validator->validate();

        return [
            'hours.periods' => collect($periods)->mapWithKeys(fn ($n) => [$n => ['start' => $d['periods'][$n]['start'], 'end' => $d['periods'][$n]['end']]])->all(),
            'hours.saturday' => $d['saturday'],
            'hours.wednesday_off' => $request->boolean('wednesday_off'),
        ];
    }

    private function validateNotes(Request $request): array
    {
        $validator = validator($request->all(), [
            'weight_devoir' => ['required', 'integer', 'between:0,10'],
            'weight_composition' => ['required', 'integer', 'between:0,10'],
            'appreciations' => ['array', 'max:10'],
            'appreciations.*.min' => ['nullable', 'integer', 'between:0,20'],
            'appreciations.*.label' => ['nullable', 'string', 'max:30'],
            'mentions' => ['array', 'max:6'],
            'mentions.*.min' => ['nullable', 'integer', 'between:1,20'],
            'mentions.*.label' => ['nullable', 'string', 'max:30'],
        ], [], ['weight_devoir' => 'poids des devoirs', 'weight_composition' => 'poids de la composition',
            'appreciations.*.min' => 'seuil', 'appreciations.*.label' => 'appréciation', 'mentions.*.min' => 'seuil', 'mentions.*.label' => 'distinction']);

        $validator->after(function (Validator $v) use ($request) {
            if ((int) $request->input('weight_devoir') + (int) $request->input('weight_composition') === 0) {
                $v->errors()->add('weight_devoir', 'Les devoirs et la composition ne peuvent pas peser zéro tous les deux.');
            }
            foreach (['appreciations' => 'appréciation', 'mentions' => 'distinction'] as $field => $name) {
                $rows = $this->rows($request->input($field, []));
                if ($rows->contains(fn ($r) => $r['min'] === null || $r['label'] === '')) {
                    $v->errors()->add($field, "Chaque $name doit avoir un seuil et un libellé (videz les deux pour supprimer une ligne).");
                } elseif ($rows->pluck('min')->duplicates()->isNotEmpty()) {
                    $v->errors()->add($field, "Deux lignes ont le même seuil ($name).");
                }
            }
            $rows = $this->rows($request->input('appreciations', []));
            if (! $rows->contains(fn ($r) => $r['min'] === 0)) {
                $v->errors()->add('appreciations', 'Le barème des appréciations doit avoir une ligne au seuil 0 pour les plus faibles moyennes.');
            }
        });
        $validator->validate();

        $clean = fn ($field) => $this->rows($request->input($field, []))->sortByDesc('min')->values()->all();

        return [
            'grades.weights' => ['devoir' => (int) $request->input('weight_devoir'), 'composition' => (int) $request->input('weight_composition')],
            'grades.appreciations' => $clean('appreciations'),
            'grades.mentions' => $clean('mentions'),
        ];
    }

    private function validateMessages(Request $request): array
    {
        $d = $request->validate(['sms_max_segments' => ['required', 'integer', 'between:1,4']], [], ['sms_max_segments' => 'nombre de SMS']);

        return ['sms.max_segments' => (int) $d['sms_max_segments']];
    }

    private function validateCahier(Request $request): array
    {
        $d = $request->validate([
            'late_entry_days' => ['required', 'integer', 'between:0,60'],
            'parent_horizon_days' => ['required', 'integer', 'between:1,60'],
            'stale_after_days' => ['required', 'integer', 'between:1,60'],
        ], [], ['late_entry_days' => 'délai de rattrapage', 'parent_horizon_days' => 'période visible par les parents', 'stale_after_days' => 'délai avant alerte']);

        return [
            'logbook.late_entry_days' => (int) $d['late_entry_days'],
            'logbook.parent_horizon_days' => (int) $d['parent_horizon_days'],
            'logbook.stale_after_days' => (int) $d['stale_after_days'],
        ];
    }

    private function validateInscriptions(Request $request): array
    {
        $d = $request->validate(['fee_due_days' => ['required', 'integer', 'between:1,90']], [], ['fee_due_days' => 'délai de paiement']);

        return ['enrolment.fee_due_days' => (int) $d['fee_due_days']];
    }

    /** Lignes de barème non vides : [['min' => int|null, 'label' => string], …]. */
    private function rows(mixed $input): Collection
    {
        return collect(is_array($input) ? $input : [])
            ->map(fn ($r) => [
                'min' => isset($r['min']) && $r['min'] !== '' ? (int) $r['min'] : null,
                'label' => trim((string) ($r['label'] ?? '')),
            ])
            ->reject(fn ($r) => $r['min'] === null && $r['label'] === '')
            ->values();
    }

    /**
     * Mensualité par niveau, lue sur les classes de l'année en cours.
     *
     * @return Collection<string, array{amount: int, mixed: bool, classes: int}>
     */
    private function tuitionByLevel(): Collection
    {
        $year = SchoolYear::current();
        if (! $year) {
            return collect();
        }
        $order = array_flip(config('inscriptions.levels'));

        return Classroom::where('school_year_id', $year->id)->get(['level', 'monthly_fee'])
            ->groupBy('level')
            ->sortBy(fn ($c, $level) => $order[$level] ?? 99)
            ->map(fn ($classes) => [
                'amount' => (int) $classes->max('monthly_fee'),
                'mixed' => $classes->pluck('monthly_fee')->unique()->count() > 1,
                'classes' => $classes->count(),
            ]);
    }

    /**
     * Nouvelle mensualité d'un niveau : toutes ses classes de l'année en cours
     * et des années suivantes déjà préparées. Les mensualités déjà émises ne changent pas.
     */
    private function saveTuition(array $amounts): void
    {
        $year = SchoolYear::current();
        if (! $year || $amounts === []) {
            return;
        }
        $years = SchoolYear::where('starts_on', '>=', $year->starts_on)->pluck('id');
        foreach ($amounts as $level => $amount) {
            Classroom::whereIn('school_year_id', $years)->where('level', $level)->update(['monthly_fee' => $amount]);
        }
    }
}
