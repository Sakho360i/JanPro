<?php

namespace Tests\Feature;

use App\Enums\AttendanceStatus;
use App\Enums\Cycle;
use App\Enums\FeeKind;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\CanteenMeal;
use App\Models\CanteenMenu;
use App\Models\CanteenSubscription;
use App\Models\Classroom;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\AdminDashboard;
use App\Services\Canteen\CanteenInvoicer;
use App\Services\PaymentRecorder;
use App\Services\ReminderService;
use App\Support\Fcfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Module « Cantine » : menus, inscriptions, pointage, forfait facturé et payé avec les mensualités. */
class CanteenModuleTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $cm2;

    private Classroom $quatrieme;

    private User $admin;

    private User $secretariat;

    private Student $awa;

    private Student $moussa;

    private Student $other;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 11:30:00'); // jeudi

        $this->cm2 = Classroom::factory()->create(['name' => 'CM2 A']);
        $this->quatrieme = Classroom::factory()->create(['name' => '4e B', 'level' => '4e', 'cycle' => Cycle::College, 'monthly_fee' => 35000]);
        $this->admin = User::factory()->role(Role::Admin)->create();
        $this->secretariat = User::factory()->role(Role::Secretariat)->create();

        $this->awa = Student::factory()->for($this->cm2)->create(['first_name' => 'Awa', 'last_name' => 'Ndiaye']);
        $this->moussa = Student::factory()->for($this->quatrieme)->create(['first_name' => 'Moussa', 'last_name' => 'Sarr']);
        $this->other = Student::factory()->for($this->cm2)->create(['first_name' => 'Pape', 'last_name' => 'Kane']);

        $this->parent = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make(['phone' => '77 412 08 33']);
        $guardian->user_id = $this->parent->id;
        $guardian->save();
        $guardian->students()->attach([$this->awa->id => ['is_primary' => true], $this->moussa->id => ['is_primary' => true]]);
        Guardian::factory()->create(['phone' => '77 000 00 01'])->students()->attach($this->other, ['is_primary' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function subscribe(Student $s, string $from = '2026-10-01', ?string $allergies = null): CanteenSubscription
    {
        return CanteenSubscription::create(['student_id' => $s->id, 'starts_on' => $from, 'allergies' => $allergies]);
    }

    private function canteenFees(?Student $s = null)
    {
        return Fee::ofKind(FeeKind::Cantine)->when($s, fn ($q) => $q->where('student_id', $s->id))->get();
    }

    // --- Accès ---------------------------------------------------------------

    public function test_staff_pages_are_reserved_to_admin_and_secretariat(): void
    {
        $this->get(route('parent.cantine.index'))->assertRedirect(route('login'));
        $teacher = User::factory()->role(Role::Enseignant)->create();
        foreach ([$teacher, $this->parent] as $user) {
            $this->actingAs($user)->get(route('admin.cantine.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.cantine.pointage'))->assertForbidden();
        }
        foreach ([$this->admin, $this->secretariat] as $user) {
            $this->actingAs($user)->get(route('admin.cantine.index'))->assertOk()->assertSee('Cantine');
            $this->actingAs($user)->get(route('admin.cantine.inscrits'))->assertOk();
            $this->actingAs($user)->get(route('admin.cantine.pointage'))->assertOk();
        }
    }

    // --- Menus ---------------------------------------------------------------

    public function test_staff_publishes_the_week_menus_and_parents_see_them(): void
    {
        $this->actingAs($this->secretariat)->post(route('admin.cantine.menus.save'), [
            'semaine' => '2026-12-07',
            'menus' => [
                '2026-12-07' => ['main' => 'Thiéboudienne', 'dessert' => 'Banane', 'allergens' => 'poisson'],
                '2026-12-08' => ['main' => 'Mafé', 'allergens' => 'arachide'],
                '2026-12-12' => ['main' => 'Samedi ignoré'],
                '2026-12-20' => ['main' => 'Hors semaine ignoré'],
            ],
        ])->assertRedirect(route('admin.cantine.index', ['semaine' => '2026-12-07']));

        $this->assertSame(['2026-12-07', '2026-12-08'], CanteenMenu::orderBy('date')->get()->map(fn ($m) => $m->date->toDateString())->all());

        // Un plat vide supprime le menu du jour.
        $this->actingAs($this->admin)->post(route('admin.cantine.menus.save'), [
            'semaine' => '2026-12-07', 'menus' => ['2026-12-08' => ['main' => '']],
        ]);
        $this->assertSame(1, CanteenMenu::count());

        $this->actingAs($this->parent)->get(route('parent.cantine.index'))
            ->assertOk()->assertSee('Thiéboudienne')->assertSee('Contient : poisson')->assertSee('Menu pas encore publié');
    }

    // --- Inscriptions -------------------------------------------------------

    public function test_staff_subscription_this_month_bills_the_full_month_at_the_cycle_price(): void
    {
        $this->actingAs($this->secretariat)->post(route('admin.cantine.inscrits.store'), [
            'student_id' => $this->moussa->id, 'starts_on' => '2026-12-14', 'allergies' => ' Arachide ',
        ])->assertRedirect(route('admin.cantine.inscrits'));

        $sub = CanteenSubscription::firstOrFail();
        $this->assertSame('Arachide', $sub->allergies);
        $this->assertSame($this->secretariat->id, $sub->created_by);
        $fee = $this->canteenFees($this->moussa)->sole();
        $this->assertSame(['2026-12', 17500], [$fee->period, $fee->amount]); // collège

        // Pas de double inscription.
        $this->actingAs($this->secretariat)->post(route('admin.cantine.inscrits.store'), [
            'student_id' => $this->moussa->id, 'starts_on' => '2026-12-15',
        ])->assertSessionHasErrors('student');
        $this->assertSame(1, CanteenSubscription::count());

        // Pas de démarrage dans un mois passé.
        $this->actingAs($this->secretariat)->post(route('admin.cantine.inscrits.store'), [
            'student_id' => $this->awa->id, 'starts_on' => '2026-11-30',
        ])->assertSessionHasErrors('starts_on');
    }

    public function test_parent_subscribes_from_next_month_and_can_cancel_before_it_starts(): void
    {
        $this->actingAs($this->parent)->post(route('parent.cantine.subscribe', $this->awa), ['allergies' => 'Arachide'])
            ->assertRedirect(route('parent.cantine.index'));

        $sub = CanteenSubscription::where('student_id', $this->awa->id)->sole();
        $this->assertSame('2027-01-01', $sub->starts_on->toDateString());
        $this->assertCount(0, $this->canteenFees(), 'pas de forfait pour un mois non commencé');

        $this->actingAs($this->parent)->get(route('parent.cantine.index'))->assertSee('Inscrit·e à partir du 1 janvier');

        $this->actingAs($this->parent)->post(route('parent.cantine.stop', $this->awa))->assertRedirect();
        $this->assertSame(0, CanteenSubscription::count(), "l'inscription non commencée est annulée");
    }

    public function test_parent_stop_takes_effect_at_the_end_of_the_month(): void
    {
        $sub = $this->subscribe($this->awa);
        $this->actingAs($this->parent)->post(route('parent.cantine.stop', $this->awa))->assertRedirect();

        $this->assertSame('2026-12-31', $sub->fresh()->ends_on->toDateString());
        $this->assertSame($this->parent->id, $sub->fresh()->ended_by);
        $this->assertFalse(CanteenSubscription::activeOn(Carbon::parse('2027-01-04'))->exists());
    }

    public function test_parent_cannot_touch_another_family(): void
    {
        $this->subscribe($this->other);
        $this->actingAs($this->parent)->post(route('parent.cantine.subscribe', $this->other))->assertNotFound();
        $this->actingAs($this->parent)->post(route('parent.cantine.stop', $this->other))->assertNotFound();
        $this->actingAs($this->parent)->post(route('parent.cantine.allergies', $this->other), ['allergies' => 'x'])->assertNotFound();
        $this->assertNull(CanteenSubscription::first()->ends_on);
        $this->actingAs($this->parent)->get(route('parent.cantine.index'))->assertDontSee('Pape');
    }

    public function test_parent_updates_allergies(): void
    {
        $sub = $this->subscribe($this->awa);
        $this->actingAs($this->parent)->post(route('parent.cantine.allergies', $this->awa), ['allergies' => 'Arachide, œufs']);
        $this->assertSame('Arachide, œufs', $sub->fresh()->allergies);

        $this->actingAs($this->admin)->get(route('admin.cantine.index'))->assertSee('Arachide, œufs');
    }

    // --- Pointage -----------------------------------------------------------

    public function test_attendance_records_meals_only_for_subscribed_students_and_can_be_corrected(): void
    {
        $this->subscribe($this->awa, '2026-10-01', 'Arachide');
        $this->subscribe($this->other);
        $outsider = Student::factory()->for($this->cm2)->create();
        AttendanceRecord::create(['student_id' => $this->other->id, 'date' => '2026-12-10', 'status' => AttendanceStatus::Absent]);
        CanteenMenu::create(['date' => '2026-12-10', 'main' => 'Mafé', 'allergens' => 'Arachide, lait']);

        $this->actingAs($this->secretariat)->get(route('admin.cantine.pointage.classe', $this->cm2))
            ->assertOk()->assertSee('Allergie : Arachide')->assertSee('le menu du jour contient arachide')->assertSee("Absent·e à l'appel", false)->assertDontSee($outsider->last_name);

        $this->actingAs($this->secretariat)->post(route('admin.cantine.pointage.save', $this->cm2), [
            'date' => '2026-12-10', 'served' => [$this->awa->id, $this->other->id, $outsider->id, $this->moussa->id],
        ])->assertRedirect(route('admin.cantine.pointage', ['date' => '2026-12-10']));

        $this->assertEqualsCanonicalizing([$this->awa->id, $this->other->id], CanteenMeal::pluck('student_id')->all());
        $this->assertSame($this->secretariat->id, CanteenMeal::first()->served_by);

        // Correction : Pape n'a finalement pas mangé.
        $this->actingAs($this->secretariat)->post(route('admin.cantine.pointage.save', $this->cm2), [
            'date' => '2026-12-10', 'served' => [$this->awa->id],
        ]);
        $this->assertSame([$this->awa->id], CanteenMeal::pluck('student_id')->all());

        // Ni demain, ni il y a plus d'un mois.
        $this->actingAs($this->secretariat)->post(route('admin.cantine.pointage.save', $this->cm2), ['date' => '2026-12-11', 'served' => [$this->awa->id]])
            ->assertSessionHasErrors('date');
        $this->actingAs($this->secretariat)->post(route('admin.cantine.pointage.save', $this->cm2), ['date' => '2026-11-01', 'served' => [$this->awa->id]])
            ->assertSessionHasErrors('date');

        $this->actingAs($this->parent)->get(route('parent.cantine.index'))->assertSee('1</strong> repas pris', false);
    }

    // --- Facturation et paiement -------------------------------------------

    public function test_monthly_invoicing_is_idempotent_and_follows_subscriptions(): void
    {
        $this->subscribe($this->awa);
        $this->subscribe($this->moussa, '2027-02-01');
        $ended = $this->subscribe($this->other);
        $ended->update(['ends_on' => '2026-12-31']);

        $this->artisan('jangpro:facturer-cantine', ['--mois' => '2027-01'])->assertSuccessful()
            ->expectsOutputToContain('1 forfait(s) cantine créé(s) pour 2027-01');
        $this->artisan('jangpro:facturer-cantine', ['--mois' => '2027-01'])->assertSuccessful()
            ->expectsOutputToContain('0 forfait(s) cantine créé(s)');

        $fee = $this->canteenFees()->sole();
        $this->assertSame([$this->awa->id, 15000, '2027-01-15'], [$fee->student_id, $fee->amount, $fee->due_on->toDateString()]);

        // La facturation des mensualités n'est pas gênée par le forfait cantine du même mois.
        $this->artisan('jangpro:facturer', ['--mois' => '2027-01'])->assertSuccessful();
        $this->assertSame(3, Fee::tuition()->where('period', '2027-01')->count());

        $this->artisan('jangpro:facturer-cantine', ['--mois' => '2027-13'])->assertExitCode(2);
    }

    public function test_parent_pays_tuition_and_canteen_together_with_one_receipt(): void
    {
        Fee::create(['student_id' => $this->awa->id, 'period' => '2026-12', 'amount' => 25000, 'due_on' => '2026-12-15']);
        $this->subscribe($this->awa);
        $this->artisan('jangpro:facturer-cantine')->assertSuccessful();

        $recorder = app(PaymentRecorder::class);
        $this->assertSame(40000, $recorder->outstanding($this->awa));
        $this->actingAs($this->parent)->get(route('parent.accueil'))->assertSee(Fcfa::format(40000))->assertSee('Mensualité 2026-12');

        $receipt = $recorder->record($this->awa, 40000, PaymentMethod::Wave, 'W-1');
        $this->assertSame(0, $recorder->outstanding($this->awa));
        $this->assertSame(2, Payment::where('receipt_id', $receipt->id)->count());

        $this->actingAs($this->admin)->get(route('admin.receipts.show', $receipt))->assertSee('Cantine décembre 2026');
    }

    public function test_canteen_fees_do_not_distort_tuition_collection_but_are_reminded(): void
    {
        $this->subscribe($this->awa);
        app(CanteenInvoicer::class)->invoice(Carbon::parse('2026-12-01'));

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
        $this->assertSame(0, (new AdminDashboard(Carbon::today()))->collection()['expected']);

        $fee = $this->canteenFees($this->awa)->sole();
        app(ReminderService::class)->remind($fee, $this->admin);
        $this->assertDatabaseHas('outbound_messages', ['purpose' => 'relance', 'student_id' => $this->awa->id]);
        $this->assertStringContainsString('la cantine de décembre 2026', OutboundMessage::latest('id')->first()->body);
    }

    public function test_dashboard_kpis_and_class_counts(): void
    {
        $this->subscribe($this->awa, '2026-10-01', 'Arachide');
        $this->subscribe($this->other);
        CanteenMeal::create(['student_id' => $this->awa->id, 'date' => '2026-12-10']);

        $this->actingAs($this->admin)->get(route('admin.cantine.index'))
            ->assertOk()
            ->assertSeeInOrder(['Élèves inscrits', '2', 'Repas servis aujourd\'hui', '1'])
            ->assertSee('Awa Ndiaye');

        $this->actingAs($this->admin)->get(route('admin.cantine.pointage'))->assertSee('1 / 2');
    }
}
