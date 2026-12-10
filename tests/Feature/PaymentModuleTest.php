<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Payment;
use App\Models\PaymentIntent;
use App\Models\PaymentReminder;
use App\Models\Receipt;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\PaymentRecorder;
use App\Services\ReminderService;
use Database\Seeders\DemoSchoolSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use ZipArchive;

class PaymentModuleTest extends TestCase
{
    use RefreshDatabase;

    private Student $paid;     // décembre payé

    private Student $pending;  // décembre à payer, pas encore échu

    private Student $late;     // octobre et novembre impayés

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 08:30:00'); // jeudi, échéance le 15

        $class = Classroom::factory()->create(['name' => 'CM2 A', 'monthly_fee' => 25000]);
        $this->paid = $this->student('Aminata', 'Ba', $class, '77 111 11 11');
        $this->pending = $this->student('Ousmane', 'Gueye', $class, '77 222 22 22');
        $this->late = $this->student('Moussa', 'Sarr', $class, '77 333 33 33');

        foreach ([$this->paid, $this->pending, $this->late] as $s) {
            foreach (['2026-10', '2026-11', '2026-12'] as $period) {
                $fee = Fee::create(['student_id' => $s->id, 'period' => $period, 'amount' => 25000, 'due_on' => $period.'-15']);
                $isPaid = $s->is($this->paid) || ($s->is($this->pending) && $period !== '2026-12');
                if ($isPaid) {
                    Payment::create(['fee_id' => $fee->id, 'amount' => 25000, 'method' => PaymentMethod::Wave, 'paid_at' => $period.'-03 10:00:00']);
                }
            }
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function student(string $first, string $last, Classroom $class, string $phone): Student
    {
        $s = Student::factory()->for($class)->create(['first_name' => $first, 'last_name' => $last]);
        Guardian::factory()->create(['phone' => $phone, 'last_name' => $last])->students()->attach($s, ['is_primary' => true]);

        return $s;
    }

    private function staff(): User
    {
        return User::factory()->role(Role::Secretariat)->create();
    }

    private function parentOf(Student $child): User
    {
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = $child->guardians()->first();
        $guardian->user_id = $user->id;
        $guardian->save();

        return $user;
    }

    public function test_teachers_and_parents_cannot_reach_payment_module(): void
    {
        $receipt = app(PaymentRecorder::class)->record($this->pending, 25000, PaymentMethod::Especes);
        $teacher = User::factory()->role(Role::Enseignant)->create();
        $teacher->classrooms()->attach($this->late->classroom_id);
        $parent = $this->parentOf($this->late);

        foreach ([$teacher, $parent] as $user) {
            $this->actingAs($user)->get(route('admin.payments.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.payments.export'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.receipts.show', $receipt))->assertForbidden();
            $this->actingAs($user)->post(route('admin.payments.store'), ['eleve' => $this->late->matricule, 'amount' => 25000, 'method' => 'especes'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.reminders.bulk'))->assertForbidden();
        }
        $this->actingAs($teacher)->post(route('parent.payments.store'), ['student' => $this->late->id, 'method' => 'wave'])->assertForbidden();

        $this->assertSame(1, Receipt::count());
        $this->assertSame(0, PaymentReminder::count());
        $this->get(route('admin.payments.index'))->assertForbidden(); // toujours connecté en parent
    }

    public function test_list_counts_filters_and_search(): void
    {
        $staff = $this->staff();

        $this->actingAs($staff)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('Mensualité de décembre 2026')
            ->assertSee('Toutes · 3')->assertSee('Payées · 1')->assertSee('En attente · 1')->assertSee('En retard · 1')
            ->assertSee('Relancer les 1 retards')
            ->assertSee('Échéance 15/12')
            ->assertSee('Retard 56 j')
            ->assertSee('50'."\u{202F}".'000'); // Moussa : octobre + novembre

        $this->actingAs($staff)->get(route('admin.payments.index', ['statut' => 'retard']))
            ->assertOk()->assertSee('Retard 56 j')->assertDontSee('Aminata Ba')->assertDontSee('Échéance 15/12');
        $this->actingAs($staff)->get(route('admin.payments.index', ['statut' => 'payees']))
            ->assertOk()->assertSee('Aminata Ba')->assertSee('03/12/2026')->assertDontSee('Retard 56 j')->assertDontSee('Échéance 15/12');
        $this->actingAs($staff)->get(route('admin.payments.index', ['q' => 'gue']))
            ->assertOk()->assertSee('Échéance 15/12')->assertDontSee('Retard 56 j');
        $this->actingAs($staff)->get(route('admin.payments.index', ['q' => 'cm2 sarr']))
            ->assertOk()->assertSee('Retard 56 j')->assertDontSee('Échéance 15/12');
        $this->actingAs($staff)->get(route('admin.payments.index', ['statut' => 'inconnu']))->assertSessionHasErrors('statut');
    }

    public function test_counter_payment_settles_oldest_months_first_and_sends_receipt(): void
    {
        $response = $this->actingAs($this->staff())->post(route('admin.payments.store'), [
            'eleve' => 'Moussa Sarr — CM2 A ('.$this->late->matricule.')',
            'amount' => 37500,
            'method' => 'orange_money',
            'reference' => 'OM-123',
        ]);

        $receipt = Receipt::sole();
        $response->assertRedirect(route('admin.receipts.show', $receipt));
        $this->assertSame(37500, $receipt->amount);
        $this->assertMatchesRegularExpression('/^R2026-\d{6}$/', $receipt->number);
        $this->assertNotNull($receipt->sent_at);

        $fees = $this->late->fees()->withSum('payments', 'amount')->orderBy('period')->get();
        $this->assertSame([0, 12500, 25000], $fees->map->balance()->all());

        $sms = OutboundMessage::sole();
        $this->assertSame('77 333 33 33', $sms->recipient);
        $this->assertSame('simule', $sms->status);
        $this->assertStringContainsString($receipt->number, $sms->body);

        $this->get(route('admin.receipts.show', $receipt))->assertOk()
            ->assertSee('Reçu '.$receipt->number)->assertSee('Octobre 2026')->assertSee('Novembre 2026');
    }

    public function test_counter_payment_rejects_overpayment_and_unknown_student(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->post(route('admin.payments.store'), ['eleve' => $this->late->matricule, 'amount' => 100000, 'method' => 'especes'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($staff)->post(route('admin.payments.store'), ['eleve' => $this->paid->matricule, 'amount' => 1000, 'method' => 'especes'])
            ->assertSessionHasErrors('amount');
        $this->actingAs($staff)->post(route('admin.payments.store'), ['eleve' => 'Personne', 'amount' => 1000, 'method' => 'especes'])
            ->assertSessionHasErrors('eleve');
        $this->actingAs($staff)->post(route('admin.payments.store'), ['eleve' => $this->late->matricule, 'amount' => 1000, 'method' => 'cheque'])
            ->assertSessionHasErrors('method');

        $this->assertSame(0, Receipt::count());
        $this->expectException(ValidationException::class);
        app(PaymentRecorder::class)->record($this->late, 0, PaymentMethod::Especes);
    }

    public function test_excel_export_contains_filtered_rows(): void
    {
        $response = $this->actingAs($this->staff())->get(route('admin.payments.export', ['statut' => 'retard']));

        $response->assertOk()->assertDownload('mensualites-2026-12-retard.xlsx');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($response->getFile()->getPathname()));
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('Sarr', $sheet);
        $this->assertStringContainsString('77 333 33 33', $sheet);
        $this->assertStringNotContainsString('Gueye', $sheet);
        $this->assertStringContainsString('<v>50000</v>', $sheet);
    }

    public function test_bulk_reminder_targets_each_late_student_once_per_day(): void
    {
        $staff = $this->staff();
        $this->actingAs($staff)->from(route('admin.payments.index'))->post(route('admin.reminders.bulk'))
            ->assertRedirect(route('admin.payments.index'))->assertSessionHas('status');

        $reminder = PaymentReminder::sole();
        $this->assertSame('2026-10', $reminder->fee->period);
        $this->assertFalse($reminder->automatic);
        $this->assertStringContainsString("mensualité d'octobre 2026", OutboundMessage::sole()->body);
        $this->assertStringContainsString('total restant dû : 75'."\u{202F}".'000 FCFA', OutboundMessage::sole()->body);

        $this->actingAs($staff)->post(route('admin.reminders.bulk'));
        $this->assertSame(1, PaymentReminder::count());
    }

    public function test_automatic_rules_follow_the_calendar_without_duplicates(): void
    {
        $service = app(ReminderService::class);
        $dec = Fee::where('student_id', $this->pending->id)->where('period', '2026-12')->sole();

        // 10/12 : lien de paiement pour décembre (Ousmane, Moussa), J+10 (SMS + appel) pour octobre et novembre de Moussa.
        $this->assertSame(['fees' => 4, 'messages' => 6, 'skipped' => 0], $service->runAutomatic(Carbon::parse('2026-12-10')));
        $this->assertSame('lien_paiement', $dec->reminders()->sole()->rule);
        $this->assertSame(3, OutboundMessage::where('channel', 'sms')->where('student_id', $this->late->id)->count());
        $this->assertSame(2, OutboundMessage::where('channel', 'appel')->count());

        // Même jour : rien de nouveau.
        $this->assertSame(0, $service->runAutomatic(Carbon::parse('2026-12-10'))['messages']);

        // Prochain envoi : J+5 de décembre, le dimanche 20/12 reporté au lundi 21 à 9 h.
        $this->assertSame('2026-12-21 09:00', $service->nextRun(Carbon::parse('2026-12-10 10:00'))->format('Y-m-d H:i'));

        $service->runAutomatic(Carbon::parse('2026-12-21'));
        $this->assertSame(['lien_paiement', 'rappel_j5'], $dec->reminders()->orderBy('id')->pluck('rule')->all());
        $this->assertSame('whatsapp', $dec->reminders()->latest('id')->first()->channel->value);

        $service->runAutomatic(Carbon::parse('2026-12-28'));
        $this->assertSame(['sms', 'appel'], $dec->reminders()->where('rule', 'rappel_j10')->pluck('channel')->map->value->all());

        // Une mensualité payée n'est plus relancée.
        Payment::create(['fee_id' => $dec->id, 'amount' => 25000, 'method' => PaymentMethod::Wave, 'paid_at' => now()]);
        $before = PaymentReminder::count();
        $service->runAutomatic(Carbon::parse('2027-01-30'));
        $this->assertSame(0, $dec->reminders()->count() - 4);
        $this->assertSame($before, PaymentReminder::count()); // Moussa a déjà reçu J+10
    }

    public function test_reminder_command_and_dry_run(): void
    {
        $this->artisan('jangpro:relances --simulation-seche')->assertSuccessful();
        $this->assertSame(0, OutboundMessage::count());

        $this->artisan('jangpro:relances')->assertSuccessful();
        $this->assertSame(6, OutboundMessage::count());
    }

    public function test_monthly_invoicing_is_idempotent(): void
    {
        $this->artisan('jangpro:facturer', ['--mois' => '2027-01'])->assertSuccessful();
        $this->assertSame(3, Fee::where('period', '2027-01')->count());
        $this->assertSame('2027-01-15', Fee::where('period', '2027-01')->first()->due_on->toDateString());

        $this->artisan('jangpro:facturer', ['--mois' => '2027-01'])->assertSuccessful();
        $this->assertSame(3, Fee::where('period', '2027-01')->count());

        $this->artisan('jangpro:facturer', ['--mois' => '2027-13'])->assertFailed();
        $this->artisan('jangpro:facturer', ['--mois' => '2027-09'])->assertSuccessful(); // hors année scolaire
        $this->assertSame(0, Fee::where('period', '2027-09')->count());
    }

    public function test_parent_pays_online_with_simulated_provider(): void
    {
        $parent = $this->parentOf($this->late);

        $this->actingAs($parent)->get(route('parent.accueil'))->assertOk()->assertSee('Payer avec Wave');

        $response = $this->actingAs($parent)->post(route('parent.payments.store'), ['student' => $this->late->id, 'method' => 'wave']);
        $intent = PaymentIntent::sole();
        $response->assertRedirect(route('parent.payments.show', $intent));
        $this->assertSame(75000, $intent->amount);

        $this->actingAs($parent)->get(route('parent.payments.show', $intent))->assertOk()->assertSee('75'."\u{202F}".'000 FCFA');

        // Un autre parent ne voit ni ne confirme ce paiement.
        $other = $this->parentOf($this->pending);
        $this->actingAs($other)->get(route('parent.payments.show', $intent))->assertNotFound();
        $this->actingAs($other)->post(route('parent.payments.confirm', $intent))->assertNotFound();

        $this->actingAs($parent)->post(route('parent.payments.confirm', $intent));
        $intent->refresh();
        $this->assertSame('reussi', $intent->status->value);
        $this->assertSame(0, app(PaymentRecorder::class)->outstanding($this->late));
        $this->actingAs($parent)->get(route('parent.receipts.show', $intent->receipt))->assertOk()->assertSee('Wave');
        $this->actingAs($other)->get(route('parent.receipts.show', $intent->receipt))->assertNotFound();

        // Confirmer deux fois n'encaisse pas deux fois.
        $this->actingAs($parent)->post(route('parent.payments.confirm', $intent));
        $this->assertSame(1, Receipt::count());
    }

    public function test_parent_cannot_pay_for_another_child_or_in_cash(): void
    {
        $parent = $this->parentOf($this->late);

        $this->actingAs($parent)->post(route('parent.payments.store'), ['student' => $this->pending->id, 'method' => 'wave'])->assertNotFound();
        $this->actingAs($parent)->post(route('parent.payments.store'), ['student' => $this->late->id, 'method' => 'especes'])->assertSessionHasErrors('method');
        $this->assertSame(0, PaymentIntent::count());
    }

    public function test_demo_school_payment_page(): void
    {
        Fee::query()->delete();
        Student::query()->delete();
        Classroom::query()->delete();
        SchoolYear::query()->delete();
        $this->seed(DemoSchoolSeeder::class);
        $director = User::where('email', 'directeur@baobabs.test')->first();

        $this->actingAs($director)->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('Toutes · 642')
            ->assertSee('Relancer les');
        $this->actingAs($director)->get(route('admin.payments.index', ['q' => 'Moussa Sarr']))
            ->assertOk()->assertSee('4e B')->assertSee('En retard');
    }
}
