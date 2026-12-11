<?php

namespace App\Services\Settings;

use App\Models\SchoolSetting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Réglages de l'école que la direction modifie sans toucher au code.
 *
 * Les fichiers config/ gardent les valeurs par défaut. Au démarrage, les
 * réglages enregistrés en base (table school_settings) les remplacent dans la
 * configuration chargée : le reste de l'application continue de lire
 * config('jangpro.fee_due_day'), config('cantine.monthly_price'), etc.
 *
 * Un réglage est une clé « à plat » (ex. « fees.due_day ») ; read() la calcule
 * depuis la configuration, write() la reporte dans la configuration (avec les
 * valeurs qui en découlent : libellés des pauses, jours du cahier de textes…).
 */
class SchoolSettings
{
    /** Clés par rubrique de la page Réglages. */
    public const SECTIONS = [
        'ecole' => ['school.name', 'school.city', 'school.sms_signature'],
        'scolarite' => ['fees.due_day', 'reminders.first_offset', 'reminders.second_offset', 'reminders.send_at'],
        'cantine' => ['canteen.price.elementaire', 'canteen.price.college', 'canteen.price.lycee'],
        'horaires' => ['hours.periods', 'hours.saturday', 'hours.wednesday_off'],
        'notes' => ['grades.weights', 'grades.appreciations', 'grades.mentions'],
        'messages' => ['sms.max_segments'],
        'cahier' => ['logbook.late_entry_days', 'logbook.parent_horizon_days', 'logbook.stale_after_days'],
        'inscriptions' => ['enrolment.fee_due_days'],
    ];

    /** @var array<string, mixed> valeurs des fichiers config/, avant tout réglage. */
    private array $defaults = [];

    /** @var array<string, mixed> valeurs par défaut de config utilisées pour reconstruire les tableaux dérivés. */
    private array $base = [];

    /** @var array<string, SchoolSetting> */
    private array $stored = [];

    private bool $booted = false;

    /** Lit les réglages en base et les applique à la configuration (une fois par requête). */
    public function boot(): void
    {
        if ($this->booted) {
            return;
        }
        $this->booted = true;
        $this->base = [
            'periods' => config('emplois.periods'),
            'breaks' => config('emplois.breaks', []),
            'rules' => config('jangpro.reminders.rules'),
        ];
        $this->defaults = $this->read();

        try {
            $this->stored = SchoolSetting::with('editor:id,name')->get()->keyBy('key')->all();
        } catch (Throwable) {
            // Base absente ou pas encore migrée (installation, tests) : valeurs des fichiers config/.
            $this->stored = [];
        }

        $this->apply();
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        $this->boot();

        return $this->defaults;
    }

    /** Valeur en vigueur d'un réglage. */
    public function get(string $key): mixed
    {
        $this->boot();

        return array_key_exists($key, $this->stored) ? $this->stored[$key]->value : $this->defaults[$key];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        return collect(array_keys($this->defaults()))->mapWithKeys(fn ($k) => [$k => $this->get($k)])->all();
    }

    public function isCustom(string $key): bool
    {
        $this->boot();

        return array_key_exists($key, $this->stored);
    }

    /** Dernière modification d'une rubrique : ['at' => Carbon, 'by' => nom] ou null. */
    public function lastChange(string $section): ?array
    {
        $this->boot();
        $last = collect(self::SECTIONS[$section] ?? [])
            ->map(fn ($k) => $this->stored[$k] ?? null)->filter()
            ->sortByDesc('updated_at')->first();

        return $last ? ['at' => $last->updated_at, 'by' => $last->editor?->name] : null;
    }

    /**
     * Enregistre les réglages d'une rubrique (valeurs déjà validées). Une valeur
     * égale à celle des fichiers config/ supprime la ligne : elle redevient « par défaut ».
     *
     * @param  array<string, mixed>  $values
     */
    public function save(string $section, array $values, ?User $by): void
    {
        $this->boot();
        DB::transaction(function () use ($section, $values, $by) {
            foreach (self::SECTIONS[$section] as $key) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }
                if ($values[$key] == $this->defaults[$key]) {
                    SchoolSetting::whereKey($key)->delete();
                    unset($this->stored[$key]);

                    continue;
                }
                $setting = SchoolSetting::updateOrCreate(['key' => $key], ['value' => $values[$key], 'updated_by' => $by?->id]);
                $setting->setRelation('editor', $by);
                $this->stored[$key] = $setting;
            }
        });
        $this->apply();
    }

    /** Remet une rubrique aux valeurs des fichiers config/. */
    public function reset(string $section): void
    {
        $this->boot();
        SchoolSetting::whereIn('key', self::SECTIONS[$section])->delete();
        foreach (self::SECTIONS[$section] as $key) {
            unset($this->stored[$key]);
        }
        $this->apply();
    }

    private function apply(): void
    {
        $this->write($this->values());
    }

    /**
     * Réglages calculés depuis la configuration chargée.
     *
     * @return array<string, mixed>
     */
    private function read(): array
    {
        $rules = collect(config('jangpro.reminders.rules'))->where('anchor', 'echeance')->values();
        $afternoon = $this->afternoonPeriods();

        return [
            'school.name' => (string) config('jangpro.school.name'),
            'school.city' => (string) config('jangpro.school.city'),
            'school.sms_signature' => (string) config('messages.sms_signature'),

            'fees.due_day' => (int) config('jangpro.fee_due_day'),
            'reminders.first_offset' => (int) ($rules[0]['offset'] ?? 5),
            'reminders.second_offset' => (int) ($rules[1]['offset'] ?? 10),
            'reminders.send_at' => (string) config('jangpro.reminders.send_at'),

            'canteen.price.elementaire' => (int) config('cantine.monthly_price.elementaire'),
            'canteen.price.college' => (int) config('cantine.monthly_price.college'),
            'canteen.price.lycee' => (int) config('cantine.monthly_price.lycee'),

            'hours.periods' => collect(config('emplois.periods'))->map(fn ($p) => Arr::only($p, ['start', 'end']))->all(),
            'hours.saturday' => isset(config('emplois.days')[6]) ? 'facultatif' : 'ferme',
            'hours.wednesday_off' => $afternoon !== [] && array_values(config('emplois.closed.3', [])) === $afternoon,

            'grades.weights' => array_map('intval', config('notes.weights')),
            'grades.appreciations' => self::toRows(config('notes.appreciations')),
            'grades.mentions' => self::toRows(config('notes.mentions')),

            'sms.max_segments' => (int) config('messages.sms_max_segments'),

            'logbook.late_entry_days' => (int) config('cahier.late_entry_days'),
            'logbook.parent_horizon_days' => (int) config('cahier.parent_horizon_days'),
            'logbook.stale_after_days' => (int) config('cahier.stale_after_days'),

            'enrolment.fee_due_days' => (int) config('inscriptions.fee_due_days'),
        ];
    }

    /** Reporte les réglages dans la configuration. */
    private function write(array $v): void
    {
        $afternoon = $this->afternoonPeriods();

        $periods = [];
        foreach ($this->base['periods'] as $n => $p) {
            $periods[$n] = array_merge($p, Arr::only($v['hours.periods'][$n] ?? [], ['start', 'end']));
        }
        $breaks = [];
        foreach ($this->base['breaks'] as $after => $label) {
            if (isset($periods[$after], $periods[$after + 1])) {
                $name = trim(explode('·', $label)[0]);
                $label = $name.' · '.self::clock($periods[$after]['end']).' – '.self::clock($periods[$after + 1]['start']);
            }
            $breaks[$after] = $label;
        }

        $days = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi'];
        $saturdayOpen = $v['hours.saturday'] !== 'ferme';
        if ($saturdayOpen) {
            $days[6] = 'Samedi';
        }
        $closed = $saturdayOpen ? [6 => $afternoon] : [];
        if ($v['hours.wednesday_off']) {
            $closed[3] = $afternoon;
        }
        ksort($closed);

        $offsets = [$v['reminders.first_offset'], $v['reminders.second_offset']];
        $i = 0;
        $rules = array_map(function (array $rule) use (&$i, $offsets) {
            if ($rule['anchor'] === 'echeance' && isset($offsets[$i])) {
                $rule['offset'] = (int) $offsets[$i++];
                $rule['label'] = preg_replace('/J\+\d+/', 'J+'.$rule['offset'], $rule['label']);
            }

            return $rule;
        }, $this->base['rules']);

        config([
            'jangpro.school.name' => $v['school.name'],
            'jangpro.school.city' => $v['school.city'],
            'messages.sms_signature' => $v['school.sms_signature'],

            'jangpro.fee_due_day' => (int) $v['fees.due_day'],
            'jangpro.reminders.rules' => $rules,
            'jangpro.reminders.send_at' => $v['reminders.send_at'],

            'cantine.monthly_price' => [
                'elementaire' => (int) $v['canteen.price.elementaire'],
                'college' => (int) $v['canteen.price.college'],
                'lycee' => (int) $v['canteen.price.lycee'],
            ],

            'emplois.periods' => $periods,
            'emplois.breaks' => $breaks,
            'emplois.days' => $days,
            'emplois.optional_days' => $saturdayOpen ? [6] : [],
            'emplois.closed' => $closed,
            'cahier.school_days' => array_keys($days),

            'notes.weights' => array_map('intval', $v['grades.weights']),
            'notes.appreciations' => self::fromRows($v['grades.appreciations']),
            'notes.mentions' => self::fromRows($v['grades.mentions']),

            'messages.sms_max_segments' => (int) $v['sms.max_segments'],

            'cahier.late_entry_days' => (int) $v['logbook.late_entry_days'],
            'cahier.parent_horizon_days' => (int) $v['logbook.parent_horizon_days'],
            'cahier.stale_after_days' => (int) $v['logbook.stale_after_days'],

            'inscriptions.fee_due_days' => (int) $v['enrolment.fee_due_days'],
        ]);
    }

    /** @return list<int> créneaux de l'après-midi */
    private function afternoonPeriods(): array
    {
        return array_keys(array_filter($this->base['periods'] ?? config('emplois.periods'), fn ($p) => ($p['half'] ?? null) === 'apres-midi'));
    }

    /** [16 => 'Très bien', …] → [['min' => 16, 'label' => 'Très bien'], …] du plus haut au plus bas. */
    public static function toRows(array $thresholds): array
    {
        krsort($thresholds);

        return collect($thresholds)->map(fn ($label, $min) => ['min' => (int) $min, 'label' => (string) $label])->values()->all();
    }

    public static function fromRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row['min']] = (string) $row['label'];
        }
        krsort($out);

        return $out;
    }

    /** « 10:15 » → « 10 h 15 », « 10:00 » → « 10 h ». */
    public static function clock(string $time): string
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $h.' h'.($m ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }
}
