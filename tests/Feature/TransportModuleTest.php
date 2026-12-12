<?php

namespace Tests\Feature;

use App\Enums\BoardingStatus;
use App\Enums\Cycle;
use App\Enums\FeeKind;
use App\Enums\Role;
use App\Enums\TransportDirection;
use App\Enums\TripPeriod;
use App\Models\Classroom;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Student;
use App\Models\TransportBoarding;
use App\Models\TransportDriver;
use App\Models\TransportLine;
use App\Models\TransportStop;
use App\Models\TransportSubscription;
use App\Models\TransportTrip;
use App\Models\TransportVehicle;
use App\Models\User;
use App\Services\Transport\TransportInvoicer;
use App\Services\Transport\TripRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Module « Transport scolaire » : lignes, inscriptions, pointage hors-ligne, alertes, forfait. */
class TransportModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $secretariat;

    private User $attendant;

    private User $otherAttendant;

    private User $parent;

    private TransportLine $line;

    private TransportLine $otherLine;

    private TransportStop $near;

    private TransportStop $far;

    private Student $awa;

    private Student $ibou;

    private Student $pape;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 07:20:00'); // jeudi matin

        $cm2 = Classroom::factory()->create(['name' => 'CM2 A']);
        $college = Classroom::factory()->create(['name' => '4e B', 'level' => '4e', 'cycle' => Cycle::College, 'monthly_fee' => 35000]);
        $this->admin = User::factory()->role(Role::Admin)->create();
        $this->secretariat = User::factory()->role(Role::Secretariat)->create();
        $this->attendant = User::factory()->role(Role::Accompagnateur)->create(['name' => 'Mme Diop']);
        $this->otherAttendant = User::factory()->role(Role::Accompagnateur)->create();

        $vehicle = TransportVehicle::create(['plate' => 'TH-1200-A', 'name' => 'Car 35 places', 'capacity' => 3]);
        $this->line = new TransportLine(['name' => 'Ligne 1 · Médina Fall', 'vehicle_id' => $vehicle->id]);
        $this->line->attendant_id = $this->attendant->id;
        $this->line->save();
        $this->far = TransportStop::create(['transport_line_id' => $this->line->id, 'name' => 'Médina Fall marché', 'position' => 1, 'morning_time' => '06:55', 'evening_time' => '18:05', 'zone' => 3]);
        $this->near = TransportStop::create(['transport_line_id' => $this->line->id, 'name' => 'Nguinth', 'position' => 2, 'morning_time' => '07:12', 'evening_time' => '17:48', 'zone' => 1]);

        $this->otherLine = new TransportLine(['name' => 'Ligne 2 · Cité Lamy', 'vehicle_id' => TransportVehicle::create(['plate' => 'TH-1337-B', 'name' => 'Minibus', 'capacity' => 25])->id]);
        $this->otherLine->attendant_id = $this->otherAttendant->id;
        $this->otherLine->save();
        TransportStop::create(['transport_line_id' => $this->otherLine->id, 'name' => 'Cité Lamy', 'position' => 1, 'morning_time' => '07:00', 'evening_time' => '18:00', 'zone' => 2]);

        $this->awa = Student::factory()->for($cm2)->create(['first_name' => 'Awa', 'last_name' => 'Ndiaye', 'gender' => 'F']);
        $this->ibou = Student::factory()->for($college)->create(['first_name' => 'Ibou', 'last_name' => 'Ndiaye', 'gender' => 'M']);
        $this->pape = Student::factory()->for($cm2)->create(['first_name' => 'Pape', 'last_name' => 'Kane', 'gender' => 'M']);

        $this->parent = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make(['phone' => '77 412 08 33']);
        $guardian->user_id = $this->parent->id;
        $guardian->save();
        $guardian->students()->attach([$this->awa->id => ['is_primary' => true], $this->ibou->id => ['is_primary' => true]]);
        Guardian::factory()->create(['phone' => '77 000 00 01'])->students()->attach($this->pape, ['is_primary' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function subscribe(Student $s, TransportStop $stop, TransportDirection $dir = TransportDirection::AllerRetour, string $from = '2026-10-01'): TransportSubscription
    {
        return TransportSubscription::create(['student_id' => $s->id, 'transport_stop_id' => $stop->id, 'direction' => $dir, 'starts_on' => $from]);
    }

    private function sms(): int
    {
        return OutboundMessage::where('purpose', 'transport')->count();
    }

    // --- Accès ---------------------------------------------------------------

    public function test_pages_are_reserved_to_the_right_roles(): void
    {
        $teacher = User::factory()->role(Role::Enseignant)->create();
        foreach ([$teacher, $this->parent, $this->attendant] as $user) {
            $this->actingAs($user)->get(route('admin.transport.index'))->assertForbidden();
        }
        foreach ([$teacher, $this->parent] as $user) {
            $this->actingAs($user)->get(route('transport.accueil'))->assertForbidden();
        }
        foreach ([$this->admin, $this->secretariat] as $user) {
            $this->actingAs($user)->get(route('admin.transport.index'))->assertOk()->assertSee('Transport scolaire')->assertSee('Ligne 1 · Médina Fall');
            $this->actingAs($user)->get(route('transport.accueil'))->assertOk()->assertSee('Ligne 2 · Cité Lamy');
        }
        // L'accompagnateur arrive sur son écran de bus et n'a pas accès à la messagerie.
        $this->actingAs($this->attendant)->get('/')->assertRedirect(route('transport.accueil'));
        $this->actingAs($this->attendant)->get(route('messages.index'))->assertForbidden();
    }

    public function test_attendant_only_sees_and_records_his_own_line(): void
    {
        $this->subscribe($this->awa, $this->near);
        $this->actingAs($this->attendant)->get(route('transport.accueil'))
            ->assertOk()->assertSee('Ligne 1 · Médina Fall')->assertDontSee('Ligne 2 · Cité Lamy');
        $this->actingAs($this->attendant)->get(route('transport.trajet', [$this->otherLine, 'matin']))->assertNotFound();
        $this->actingAs($this->attendant)->postJson(route('transport.trajet.store', [$this->otherLine, 'matin']), [
            'date' => '2026-12-10', 'statuses' => [$this->awa->id => 'monte'],
        ])->assertNotFound();
        $this->actingAs($this->attendant)->get(route('transport.trajet', [$this->line, 'matin']))
            ->assertOk()->assertSee('Awa Ndiaye')->assertSee('Nguinth')->assertSee('7 h 12')
            ->assertSee('data-order="monte,absent"', false)->assertSee('js/appel.js');
    }

    // --- Pointage -------------------------------------------------------------

    public function test_offline_roll_call_is_recorded_once_and_parents_of_absents_get_one_sms(): void
    {
        $this->subscribe($this->awa, $this->near);
        $this->subscribe($this->pape, $this->far);
        $uuid = (string) Str::uuid();
        $payload = ['date' => '2026-12-10', 'client_uuid' => $uuid, 'taken_at' => '2026-12-10T07:05:00+00:00',
            'statuses' => [$this->awa->id => 'absent', $this->pape->id => 'monte']];

        $this->actingAs($this->attendant)->postJson(route('transport.trajet.store', [$this->line, 'matin']), $payload)
            ->assertOk()->assertJson(['boarded' => 1, 'absent' => 1, 'notified' => 1, 'replayed' => false]);
        $sms = OutboundMessage::where('purpose', 'transport')->sole();
        $this->assertSame('77 412 08 33', $sms->recipient);
        $this->assertStringContainsString("Awa n'était pas à l'arrêt Nguinth ce matin", $sms->body);

        // Le même envoi rejoué (réseau revenu deux fois) ne change rien.
        $this->actingAs($this->attendant)->postJson(route('transport.trajet.store', [$this->line, 'matin']), $payload)
            ->assertOk()->assertJson(['replayed' => true, 'notified' => 0]);
        // Une correction ne prévient pas une deuxième fois.
        $payload['client_uuid'] = (string) Str::uuid();
        $this->actingAs($this->attendant)->postJson(route('transport.trajet.store', [$this->line, 'matin']), $payload)
            ->assertOk()->assertJson(['notified' => 0]);

        $this->assertSame(1, $this->sms());
        $this->assertSame(1, TransportTrip::count());
        $this->assertSame(2, TransportBoarding::count());
    }

    public function test_roll_call_refuses_students_not_on_the_trip(): void
    {
        $this->subscribe($this->awa, $this->near, TransportDirection::Aller);
        $this->subscribe($this->pape, $this->far);

        // Awa ne prend que le bus du matin : elle n'est pas attendue le soir.
        $riders = TripRecorder::riders($this->line, Carbon::today(), TripPeriod::Soir);
        $this->assertSame([$this->pape->id], $riders->pluck('id')->all());
        $this->assertSame([$this->pape->id, $this->awa->id], TripRecorder::riders($this->line, Carbon::today(), TripPeriod::Matin)->pluck('id')->all());

        $this->actingAs($this->attendant)->postJson(route('transport.trajet.store', [$this->line, 'soir']), [
            'date' => '2026-12-10', 'statuses' => [$this->awa->id => 'monte'],
        ])->assertUnprocessable()->assertJsonValidationErrors('statuses');
        $this->actingAs($this->attendant)->postJson(route('transport.trajet.store', [$this->line, 'matin']), [
            'date' => '2026-12-01', 'statuses' => [$this->awa->id => 'monte'],
        ])->assertUnprocessable()->assertJsonValidationErrors('date');
    }

    public function test_delay_alert_reaches_each_family_once_and_is_rate_limited(): void
    {
        $this->subscribe($this->awa, $this->near);
        $this->subscribe($this->ibou, $this->near); // même famille : un seul SMS
        $this->subscribe($this->pape, $this->far);

        $this->actingAs($this->attendant)->post(route('transport.trajet.retard', [$this->line, 'matin']), ['minutes' => 20])
            ->assertRedirect(route('transport.trajet', [$this->line, 'matin']));
        $this->assertSame(2, $this->sms());
        $this->assertStringContainsString('environ 20 min de retard', OutboundMessage::first()->body);

        $this->actingAs($this->attendant)->post(route('transport.trajet.retard', [$this->line, 'matin']), ['minutes' => 30])
            ->assertSessionHasErrors('minutes');
        $this->assertSame(2, $this->sms());

        // Le parent voit le retard dans son appli.
        $this->actingAs($this->parent)->get(route('parent.transport.index'))->assertSee("Bus du matin en retard d'environ 20 min", false);
    }

    // --- Inscriptions et forfait --------------------------------------------

    public function test_a_full_bus_refuses_new_subscriptions(): void
    {
        $this->subscribe($this->awa, $this->near);
        $this->subscribe($this->ibou, $this->near);
        $this->subscribe($this->pape, $this->far);
        $extra = Student::factory()->for($this->awa->classroom)->create();

        $this->actingAs($this->secretariat)->post(route('admin.transport.inscrits.store'), [
            'student_id' => $extra->id, 'transport_stop_id' => $this->near->id, 'direction' => 'aller_retour', 'starts_on' => '2026-12-10',
        ])->assertSessionHasErrors('stop');
        $this->assertSame(0, $extra->transportSubscriptions()->count());
    }

    public function test_school_subscription_in_current_month_is_billed_at_once_with_zone_price(): void
    {
        $this->actingAs($this->secretariat)->post(route('admin.transport.inscrits.store'), [
            'student_id' => $this->pape->id, 'transport_stop_id' => $this->far->id, 'direction' => 'aller_retour', 'starts_on' => '2026-12-10',
        ])->assertRedirect(route('admin.transport.inscrits'));

        $fee = Fee::ofKind(FeeKind::Transport)->sole();
        $this->assertSame(15000, $fee->amount); // zone 3
        $this->assertSame('2026-12', $fee->period);
        $this->assertSame('Transport décembre 2026', $fee->label());
    }

    public function test_monthly_invoicing_is_idempotent_and_one_way_is_cheaper(): void
    {
        $this->assertSame(6000, TransportInvoicer::price(1, TransportDirection::Aller));   // 60 % de 10 000
        $this->assertSame(7500, TransportInvoicer::price(2, TransportDirection::Retour));  // 60 % de 12 500
        $this->subscribe($this->awa, $this->near, TransportDirection::Aller);
        $this->subscribe($this->pape, $this->far);

        $this->artisan('jangpro:facturer-transport', ['--mois' => '2026-12'])->assertSuccessful();
        $this->artisan('jangpro:facturer-transport', ['--mois' => '2026-12'])
            ->expectsOutputToContain('0 forfait(s) transport créé(s)')->assertSuccessful();

        $fees = Fee::ofKind(FeeKind::Transport)->pluck('amount', 'student_id');
        $this->assertEquals([$this->awa->id => 6000, $this->pape->id => 15000], $fees->all());
        $this->artisan('jangpro:facturer-transport', ['--mois' => '2026-13'])->assertFailed();
    }

    // --- Parents --------------------------------------------------------------

    public function test_parent_sees_stop_times_and_todays_boarding(): void
    {
        $this->subscribe($this->awa, $this->near);
        app(TripRecorder::class)->record($this->line, TripPeriod::Matin, Carbon::today(), [$this->awa->id => 'monte'], $this->attendant, null, Carbon::parse('2026-12-10 07:13'));

        $this->actingAs($this->parent)->get(route('parent.transport.index'))->assertOk()
            ->assertSee('Ligne 1 · Médina Fall')->assertSee('Arrêt Nguinth')->assertSee('7 h 12')->assertSee('17 h 48')
            ->assertSee('Montée à 7 h 13')
            ->assertSee("Ibou n'est pas inscrit·e au transport", false)
            ->assertDontSee('Pape');
        $this->actingAs($this->parent)->get(route('parent.accueil'))->assertSee(route('parent.transport.index'));
    }

    public function test_parent_subscribes_from_next_month_and_only_for_own_children(): void
    {
        $this->actingAs($this->parent)->post(route('parent.transport.subscribe', $this->pape), [
            'transport_stop_id' => $this->near->id, 'direction' => 'aller_retour',
        ])->assertNotFound();

        $this->actingAs($this->parent)->post(route('parent.transport.subscribe', $this->ibou), [
            'transport_stop_id' => $this->near->id, 'direction' => 'retour',
        ])->assertRedirect(route('parent.transport.index'));
        $sub = $this->ibou->transportSubscriptions()->sole();
        $this->assertSame('2027-01-01', $sub->starts_on->toDateString());
        $this->assertSame(TransportDirection::Retour, $sub->direction);
        $this->assertSame(0, Fee::ofKind(FeeKind::Transport)->count()); // facturé le 1er janvier

        $this->actingAs($this->parent)->post(route('parent.transport.stop', $this->ibou))->assertRedirect();
        $this->assertSame(0, $this->ibou->transportSubscriptions()->count()); // annulée avant d'avoir commencé
    }

    // --- Gestion des lignes ----------------------------------------------------

    public function test_staff_manage_fleet_lines_and_stops(): void
    {
        $this->actingAs($this->admin)->post(route('admin.transport.vehicules.store'), [
            'plate' => 'th-9999-z', 'name' => 'Car 40 places', 'capacity' => 40, 'insurance_expires_on' => '2026-12-20',
        ])->assertRedirect(route('admin.transport.vehicules'));
        $vehicle = TransportVehicle::where('plate', 'TH-9999-Z')->sole();
        $this->actingAs($this->admin)->post(route('admin.transport.chauffeurs.store'), ['name' => 'Modou Fall', 'phone' => '77 500 10 10'])->assertRedirect();

        $this->actingAs($this->admin)->post(route('admin.transport.lignes.store'), [
            'name' => 'Ligne 3 · Fahu', 'vehicle_id' => $vehicle->id, 'driver_id' => TransportDriver::first()->id, 'attendant_id' => $this->attendant->id,
        ])->assertRedirect();
        $line = TransportLine::where('name', 'Ligne 3 · Fahu')->sole();
        $this->assertSame($this->attendant->id, $line->attendant_id);

        // Un parent ne peut pas devenir accompagnateur d'une ligne.
        $this->actingAs($this->admin)->post(route('admin.transport.lignes.update', $line), ['name' => 'Ligne 3 · Fahu', 'attendant_id' => $this->parent->id])
            ->assertSessionHasErrors('attendant_id');

        $this->actingAs($this->admin)->post(route('admin.transport.lignes.arrets', $line), ['stops' => [
            ['name' => 'Fahu', 'morning_time' => '06:50', 'evening_time' => '18:10', 'zone' => 3],
            ['name' => '', 'morning_time' => '', 'evening_time' => ''],
            ['name' => 'Kawsara', 'morning_time' => '07:20', 'evening_time' => '17:40', 'zone' => 1],
        ]])->assertRedirect(route('admin.transport.lignes.show', $line));
        $this->assertSame(['Fahu', 'Kawsara'], $line->stops()->pluck('name')->all());

        $this->actingAs($this->admin)->post(route('admin.transport.lignes.arrets', $line), ['stops' => [
            ['name' => 'Fahu'],
        ]])->assertSessionHasErrors();

        // Alerte : l'assurance du nouveau car expire dans 10 jours.
        $this->actingAs($this->admin)->get(route('admin.transport.index'))->assertSee('Assurance du véhicule TH-9999-Z expire le 20/12/2026');
        $this->actingAs($this->admin)->get(route('admin.transport.lignes.show', $line))->assertOk()->assertSee('Kawsara');
        $this->actingAs($this->admin)->get(route('admin.transport.vehicules'))->assertOk()->assertSee('Modou Fall');
    }

    public function test_stop_with_riders_cannot_be_deleted(): void
    {
        $this->subscribe($this->awa, $this->near);
        $this->actingAs($this->admin)->post(route('admin.transport.lignes.arrets', $this->line), ['stops' => [
            ['id' => $this->far->id, 'name' => 'Médina Fall marché', 'morning_time' => '06:55', 'evening_time' => '18:05', 'zone' => 3],
            ['id' => $this->near->id, 'name' => 'Nguinth', 'morning_time' => '07:12', 'evening_time' => '17:48', 'zone' => 1, 'delete' => 1],
        ]])->assertSessionHasErrors('stops');
        $this->assertNotNull($this->near->fresh());
    }

    public function test_absent_in_bus_shows_on_admin_page(): void
    {
        $this->subscribe($this->awa, $this->near);
        app(TripRecorder::class)->record($this->line, TripPeriod::Matin, Carbon::today(), [$this->awa->id => BoardingStatus::Absent->value], $this->attendant);
        $this->actingAs($this->secretariat)->get(route('admin.transport.index'))->assertOk()
            ->assertSee('Absents au bus aujourd')->assertSee('Awa Ndiaye')->assertSee('parent prévenu');
        $this->actingAs($this->secretariat)->get(route('admin.transport.inscrits', ['q' => 'Awa']))->assertOk()->assertSee('Nguinth');
    }
}
