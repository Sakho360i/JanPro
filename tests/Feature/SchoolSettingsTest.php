<?php

namespace Tests\Feature;

use App\Models\Classroom;
use App\Models\SchoolSetting;
use App\Models\SchoolYear;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Grades\GradeCalculator;
use App\Services\Settings\SchoolSettings;
use App\Services\Timetable\Timetable;
use Database\Seeders\DemoSchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Réglages de l'école : la direction modifie tarifs, horaires et règles sans toucher au code. */
class SchoolSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $director;

    private User $secretariat;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 08:30:00');
        $this->seed(DemoSchoolSeeder::class);
        $this->director = User::where('email', 'directeur@copak.test')->firstOrFail();
        $this->secretariat = User::where('email', 'secretariat@copak.test')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_page_shows_current_values_and_is_read_only_for_secretariat(): void
    {
        $this->actingAs($this->director)->get('/admin/reglages')
            ->assertOk()
            ->assertSee("Réglages de l'école")
            ->assertSee('value="COPAK"', false)
            ->assertSee('name="due_day" min="1" max="28" value="15"', false)
            ->assertSee('name="tuition[Tle]"', false)
            ->assertSee('Très bien')
            ->assertSee('Enregistrer');

        $this->actingAs($this->secretariat)->get('/admin/reglages')
            ->assertOk()
            ->assertSee('Modifiable par la direction.')
            ->assertDontSee('>Enregistrer<', false);

        $this->actingAs(User::where('email', 'enseignant@copak.test')->first())->get('/admin/reglages')->assertForbidden();
        $this->actingAs(User::where('email', 'parent@copak.test')->first())->get('/admin/reglages')->assertForbidden();
    }

    public function test_only_the_director_can_change_settings(): void
    {
        $this->actingAs($this->secretariat)->put('/admin/reglages/messages', ['sms_max_segments' => 3])->assertForbidden();
        $this->actingAs($this->secretariat)->delete('/admin/reglages/messages')->assertForbidden();
        $this->assertSame(0, SchoolSetting::count());
    }

    public function test_director_changes_due_day_reminders_and_tuition(): void
    {
        $tuition = Classroom::where('school_year_id', SchoolYear::current()->id)->get()->groupBy('level')
            ->map(fn ($c) => $c->first()->monthly_fee)->all();
        $tuition['CM2'] = 30000;

        $this->actingAs($this->director)->put('/admin/reglages/scolarite', [
            'due_day' => 10, 'first_offset' => 3, 'second_offset' => 8, 'send_at' => '10:30', 'tuition' => $tuition,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(10, config('jangpro.fee_due_day'));
        $this->assertSame('10:30', config('jangpro.reminders.send_at'));
        $rules = collect(config('jangpro.reminders.rules'))->keyBy('key');
        $this->assertSame(3, $rules['rappel_j5']['offset']);
        $this->assertStringStartsWith('J+3 :', $rules['rappel_j5']['label']);
        $this->assertSame(8, $rules['rappel_j10']['offset']);
        $this->assertSame(0, $rules['lien_paiement']['offset']);
        $this->assertSame([30000], Classroom::where('level', 'CM2')->pluck('monthly_fee')->unique()->values()->all());
        $this->assertSame(25000, Classroom::where('level', 'CM1')->value('monthly_fee'));

        // Rechargés depuis la base au démarrage suivant.
        $this->reboot();
        $this->assertSame(10, config('jangpro.fee_due_day'));
        $this->assertSame(8, collect(config('jangpro.reminders.rules'))->firstWhere('key', 'rappel_j10')['offset']);

        $this->actingAs($this->director)->get('/admin/reglages')->assertSee('Personnalisé')->assertSee('par M. Diallo');
    }

    public function test_second_reminder_must_follow_the_first(): void
    {
        $this->actingAs($this->director)->put('/admin/reglages/scolarite', [
            'due_day' => 15, 'first_offset' => 10, 'second_offset' => 5, 'send_at' => '09:00',
        ])->assertSessionHasErrors('second_offset');
        $this->assertSame(0, SchoolSetting::count());
    }

    public function test_canteen_prices_and_school_identity(): void
    {
        $this->actingAs($this->director)->put('/admin/reglages/cantine', ['price' => ['elementaire' => 12000, 'college' => 17500, 'lycee' => 20000]])
            ->assertSessionHasNoErrors();
        $this->assertSame(['elementaire' => 12000, 'college' => 17500, 'lycee' => 20000], config('cantine.monthly_price'));

        $this->actingAs($this->director)->put('/admin/reglages/ecole', ['school_name' => 'Cours Privé Abdou Karim', 'school_city' => 'Thiès', 'sms_signature' => 'Écôle'])
            ->assertSessionHasErrors('sms_signature');
        $this->actingAs($this->director)->put('/admin/reglages/ecole', ['school_name' => 'Cours Privé Abdou Karim', 'school_city' => 'Thiès', 'sms_signature' => 'COPAK'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Cours Privé Abdou Karim', config('jangpro.school.name'));
        // Valeur identique à celle par défaut : rien n'est stocké.
        $this->assertFalse(SchoolSetting::whereKey('school.sms_signature')->exists());
        $this->assertTrue(SchoolSetting::whereKey('school.name')->exists());

        auth()->logout();
        $this->get('/connexion')->assertSee('Cours Privé Abdou Karim');
    }

    public function test_hours_saturday_and_wednesday(): void
    {
        $periods = collect(config('emplois.periods'))->map(fn ($p) => ['start' => $p['start'], 'end' => $p['end']])->all();
        $periods[1] = ['start' => '07:45', 'end' => '08:45'];
        $periods[2] = ['start' => '08:45', 'end' => '09:45'];

        $this->actingAs($this->director)->put('/admin/reglages/horaires', ['periods' => $periods, 'saturday' => 'ferme', 'wednesday_off' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertSame('07:45', Timetable::periods()[1]['start']);
        $this->assertSame('matin', Timetable::periods()[1]['half']);
        $this->assertSame('Récréation · 9 h 45 – 10 h 15', config('emplois.breaks.2'));
        $this->assertArrayNotHasKey(6, Timetable::days());
        $this->assertSame([1, 2, 3, 4, 5], config('cahier.school_days'));
        $this->assertTrue(Timetable::isOpen(3, 5));

        // Retour au samedi facultatif et au mercredi après-midi libre.
        $this->actingAs($this->director)->put('/admin/reglages/horaires', ['periods' => $periods, 'saturday' => 'facultatif', 'wednesday_off' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Timetable::isOptional(6));
        $this->assertFalse(Timetable::isOpen(3, 5));
        $this->assertFalse(Timetable::isOpen(6, 5));
        $this->assertSame([1, 2, 3, 4, 5, 6], config('cahier.school_days'));
    }

    public function test_hours_are_checked(): void
    {
        $periods = collect(config('emplois.periods'))->map(fn ($p) => ['start' => $p['start'], 'end' => $p['end']])->all();
        $periods[3] = ['start' => '09:30', 'end' => '10:30']; // chevauche le créneau 2

        $this->actingAs($this->director)->put('/admin/reglages/horaires', ['periods' => $periods, 'saturday' => 'facultatif', 'wednesday_off' => '1'])
            ->assertSessionHasErrors('periods.3.start');
    }

    public function test_saturday_cannot_close_while_lessons_are_placed(): void
    {
        $classroom = Classroom::where('school_year_id', SchoolYear::current()->id)->first();
        TimetableSlot::forceCreate([
            'school_year_id' => $classroom->school_year_id, 'classroom_id' => $classroom->id, 'weekday' => 6, 'period' => 1,
            'subject_id' => Subject::firstOrCreate(['name' => 'Mathématiques'])->id,
        ]);
        $periods = collect(config('emplois.periods'))->map(fn ($p) => ['start' => $p['start'], 'end' => $p['end']])->all();

        $this->actingAs($this->director)->put('/admin/reglages/horaires', ['periods' => $periods, 'saturday' => 'ferme', 'wednesday_off' => '1'])
            ->assertSessionHasErrors('saturday');
        $this->assertTrue(Timetable::isOptional(6));
    }

    public function test_grading_scale(): void
    {
        $this->actingAs($this->director)->put('/admin/reglages/notes', [
            'weight_devoir' => 1, 'weight_composition' => 2,
            'appreciations' => [['min' => 15, 'label' => 'Excellent'], ['min' => 10, 'label' => 'Moyen']],
            'mentions' => [],
        ])->assertSessionHasErrors('appreciations');

        $this->actingAs($this->director)->put('/admin/reglages/notes', [
            'weight_devoir' => 1, 'weight_composition' => 2,
            'appreciations' => [['min' => 10, 'label' => 'Moyen'], ['min' => '', 'label' => ''], ['min' => 15, 'label' => 'Excellent'], ['min' => 0, 'label' => 'Faible']],
            'mentions' => [['min' => 15, 'label' => 'Félicitations']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['devoir' => 1, 'composition' => 2], config('notes.weights'));
        $this->assertSame([15 => 'Excellent', 10 => 'Moyen', 0 => 'Faible'], config('notes.appreciations'));
        $this->assertSame('Excellent', GradeCalculator::appreciation(16.5, 20, config('notes.appreciations')));
        $this->assertSame('Moyen', GradeCalculator::appreciation(12, 20, config('notes.appreciations')));
        $this->assertNull(GradeCalculator::mention(14, 20, config('notes.mentions')));

        $this->reboot();
        $this->assertSame([15 => 'Excellent', 10 => 'Moyen', 0 => 'Faible'], config('notes.appreciations'));
    }

    public function test_reset_restores_defaults(): void
    {
        $this->actingAs($this->director)->put('/admin/reglages/cahier', ['late_entry_days' => 7, 'parent_horizon_days' => 21, 'stale_after_days' => 5])
            ->assertSessionHasNoErrors();
        $this->assertSame(21, config('cahier.parent_horizon_days'));
        $this->assertSame(3, SchoolSetting::count());

        $this->actingAs($this->director)->delete('/admin/reglages/cahier')->assertRedirect();
        $this->assertSame(0, SchoolSetting::count());
        $this->assertSame(14, config('cahier.parent_horizon_days'));
        $this->assertSame(14, config('cahier.late_entry_days'));
    }

    public function test_messages_and_enrolment_rules(): void
    {
        $this->actingAs($this->director)->put('/admin/reglages/messages', ['sms_max_segments' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->put('/admin/reglages/inscriptions', ['fee_due_days' => 30])->assertSessionHasNoErrors();
        $this->assertSame(1, config('messages.sms_max_segments'));
        $this->assertSame(30, config('inscriptions.fee_due_days'));
        $this->actingAs($this->director)->put('/admin/reglages/messages', ['sms_max_segments' => 9])->assertSessionHasErrors('sms_max_segments');
    }

    /** Simule un nouveau démarrage : config/ d'origine, puis réglages relus en base. */
    private function reboot(): void
    {
        foreach (['jangpro', 'notes', 'messages', 'cantine', 'emplois', 'cahier', 'inscriptions'] as $file) {
            config([$file => require config_path($file.'.php')]);
        }
        $this->app->forgetInstance(SchoolSettings::class);
        $this->app->make(SchoolSettings::class)->boot();
        $this->assertNotSame(0, SchoolSetting::count());
    }
}
