<?php

namespace Tests\Feature;

use App\Enums\EnrolmentSource;
use App\Enums\EnrolmentStatus;
use App\Enums\EnrolmentType;
use App\Enums\FeeKind;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\EnrolmentApplication;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\RegistrationFee;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Services\Enrolment\ApplicationIntake;
use App\Services\Enrolment\EnrolmentDecision;
use App\Services\Enrolment\SchoolYears;
use App\Services\MonthlyInvoicer;
use App\Services\PaymentRecorder;
use App\Support\Fcfa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Module « Inscriptions en ligne » : formulaire public, file, validation, réinscription, accès. */
class EnrolmentModuleTest extends TestCase
{
    use RefreshDatabase;

    private SchoolYear $year;

    private Classroom $cp;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        Storage::fake('local');
        $this->cp = Classroom::factory()->create(['name' => 'CP A', 'level' => 'CP']);
        $this->year = SchoolYear::current();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staff(Role $role = Role::Secretariat): User
    {
        return User::factory()->role($role)->create();
    }

    private function token(int $secondsAgo = 60): string
    {
        return Crypt::encryptString((string) (Carbon::now()->getTimestamp() - $secondsAgo));
    }

    private function form(array $override = []): array
    {
        return array_merge([
            'jeton' => $this->token(),
            'school_year_id' => $this->year->id,
            'desired_level' => 'CP',
            'first_name' => 'Mariama',
            'last_name' => 'Gueye',
            'birth_date' => '2020-05-14',
            'gender' => 'F',
            'guardian_first_name' => 'Ndèye',
            'guardian_last_name' => 'Gueye',
            'relationship' => 'mère',
            'guardian_phone' => '+221 77 318 52 40',
            'guardian_email' => 'ndeye.gueye@exemple.test',
            'consentement' => '1',
        ], $override);
    }

    private function application(array $override = [], ?SchoolYear $year = null): EnrolmentApplication
    {
        $data = app(ApplicationIntake::class)->prepare(array_merge($this->form(), ['school_year_id' => ($year ?? $this->year)->id], $override));

        return app(ApplicationIntake::class)->create($data, EnrolmentSource::EnLigne);
    }

    private function parentOf(Student ...$children): User
    {
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make();
        $guardian->user_id = $user->id;
        $guardian->save();
        $guardian->students()->attach(collect($children)->pluck('id'), ['is_primary' => true]);

        return $user;
    }

    // ---------------------------------------------------------------- Accès

    public function test_public_form_is_open_to_guests_with_strict_csp(): void
    {
        $this->get('/inscription')->assertOk()->assertSee('Demande de pré-inscription')
            ->assertHeader('Content-Security-Policy')
            ->assertSee('name="site_web"', false);
    }

    public function test_guests_cannot_reach_the_enrolment_queue(): void
    {
        $application = $this->application();

        $this->get('/admin/inscriptions')->assertRedirect(route('login'));
        $this->get(route('admin.inscriptions.show', $application))->assertRedirect(route('login'));
        $this->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => 'nouveau'])->assertRedirect(route('login'));
        $this->get('/admin/reinscriptions')->assertRedirect(route('login'));
        $this->assertSame(EnrolmentStatus::EnAttente, $application->fresh()->status);
    }

    public function test_teachers_and_parents_cannot_see_or_decide_applications(): void
    {
        $application = $this->application([], null);
        $doc = $application->documents()->create(['kind' => 'photo', 'original_name' => 'p.png', 'path' => 'inscriptions/x.png', 'mime' => 'image/png', 'size' => 10, 'sha256' => str_repeat('a', 64)]);
        $teacher = User::factory()->role(Role::Enseignant)->create();
        $teacher->classrooms()->attach($this->cp);
        $parent = User::factory()->role(Role::Parent)->create();

        foreach ([$teacher, $parent] as $user) {
            $this->actingAs($user)->get('/admin/inscriptions')->assertForbidden();
            $this->actingAs($user)->get('/admin/inscriptions/nouvelle')->assertForbidden();
            $this->actingAs($user)->get(route('admin.inscriptions.show', $application))->assertForbidden();
            $this->actingAs($user)->get(route('admin.inscriptions.document', [$application, $doc]))->assertForbidden();
            $this->actingAs($user)->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => 'nouveau'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.inscriptions.refuse', $application), ['decision_note' => 'x'])->assertForbidden();
            $this->actingAs($user)->post(route('admin.inscriptions.store'), $this->form())->assertForbidden();
            $this->actingAs($user)->get('/admin/reinscriptions')->assertForbidden();
            $this->actingAs($user)->post('/admin/annees/preparer')->assertForbidden();
        }
        $this->assertSame(EnrolmentStatus::EnAttente, $application->fresh()->status);
        $this->assertSame(1, SchoolYear::count());
    }

    public function test_staff_can_open_queue_and_application(): void
    {
        $application = $this->application();

        foreach ([Role::Admin, Role::Secretariat] as $role) {
            $this->actingAs($this->staff($role))->get('/admin/inscriptions')->assertOk()->assertSee($application->reference)->assertSee('En attente · 1');
            $this->actingAs($this->staff($role))->get(route('admin.inscriptions.show', $application))->assertOk()->assertSee("Valider l'inscription", false);
        }
    }

    public function test_only_direction_can_open_next_year(): void
    {
        $this->actingAs($this->staff(Role::Secretariat))->post('/admin/annees/preparer')->assertForbidden();
        $this->actingAs($this->staff(Role::Admin))->post('/admin/annees/preparer')->assertRedirect();

        $next = SchoolYear::where('label', '2027-2028')->first();
        $this->assertNotNull($next);
        $this->assertFalse($next->is_current);
        $this->assertSame(1, $next->classrooms()->where('name', 'CP A')->count());
    }

    public function test_documents_are_downloaded_as_attachments_and_scoped_to_their_application(): void
    {
        $this->post('/inscription', $this->form(['documents' => ['acte_naissance' => UploadedFile::fake()->createWithContent('acte.pdf', "%PDF-1.4\n%fake\n")]]))
            ->assertRedirect(route('inscription.merci'));
        $application = EnrolmentApplication::firstOrFail();
        $doc = $application->documents()->firstOrFail();
        $other = $this->application(['first_name' => 'Autre', 'guardian_phone' => '78 000 00 01']);

        $response = $this->actingAs($this->staff())->get(route('admin.inscriptions.document', [$application, $doc]));
        $response->assertOk();
        $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $this->actingAs($this->staff())->get(route('admin.inscriptions.document', [$other, $doc]))->assertNotFound();
    }

    public function test_parent_can_request_reenrolment_only_for_own_children(): void
    {
        app(SchoolYears::class)->prepareNext();
        $mine = Student::factory()->for($this->cp)->create(['first_name' => 'Awa']);
        $other = Student::factory()->for($this->cp)->create(['first_name' => 'Zeynab']);
        $parent = $this->parentOf($mine);

        $this->actingAs($parent)->get('/parent/reinscriptions')->assertOk()->assertSee('Réinscrire Awa en CE1')->assertDontSee('Zeynab');
        $this->actingAs($parent)->post(route('parent.reinscriptions.store', $other))->assertForbidden();
        $this->actingAs($parent)->post(route('parent.reinscriptions.store', $mine))->assertRedirect();
        $this->actingAs($parent)->post(route('parent.reinscriptions.store', $mine))->assertRedirect(); // pas de doublon

        $this->assertSame(1, EnrolmentApplication::count());
        $application = EnrolmentApplication::first();
        $this->assertSame($mine->id, $application->student_id);
        $this->assertSame('CE1', $application->desired_level);
        $this->assertSame(EnrolmentSource::Parent, $application->source);

        $teacher = User::factory()->role(Role::Enseignant)->create();
        $this->actingAs($teacher)->get('/parent/reinscriptions')->assertForbidden();
    }

    // ---------------------------------------------------------------- Formulaire public et anti-abus

    public function test_public_submission_creates_a_pending_application_with_private_documents(): void
    {
        $pdf = UploadedFile::fake()->createWithContent('Acte de naissance.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF");
        $png = UploadedFile::fake()->image('photo.png', 60, 80);

        $this->post('/inscription', $this->form(['documents' => ['acte_naissance' => $pdf, 'photo' => $png]]))
            ->assertRedirect(route('inscription.merci'))
            ->assertSessionHas('reference');

        $application = EnrolmentApplication::with('documents')->firstOrFail();
        $this->assertSame(EnrolmentStatus::EnAttente, $application->status);
        $this->assertSame('77 318 52 40', $application->guardian_phone); // téléphone normalisé
        $this->assertMatchesRegularExpression('/^INS-26-\d{5}$/', $application->reference);
        $this->assertNotNull($application->ip_hash);
        $this->assertCount(2, $application->documents);
        foreach ($application->documents as $doc) {
            $this->assertStringStartsWith("inscriptions/{$application->id}/", $doc->path);
            $this->assertStringNotContainsString('naissance', $doc->path); // nom aléatoire
            Storage::disk('local')->assertExists($doc->path);
        }
        // Aucun SMS à la soumission : le formulaire ne peut pas servir à écrire à un inconnu.
        $this->assertSame(0, OutboundMessage::count());

        $this->followingRedirects()->post('/inscription', $this->form(['first_name' => 'Fatou']))->assertSee('Demande reçue');
    }

    public function test_honeypot_submission_is_silently_dropped(): void
    {
        $this->post('/inscription', $this->form(['site_web' => 'http://spam.example']))->assertRedirect(route('inscription.merci'));
        $this->assertSame(0, EnrolmentApplication::count());
    }

    public function test_form_token_rejects_bots_that_are_too_fast_or_replay_old_forms(): void
    {
        $this->post('/inscription', $this->form(['jeton' => $this->token(1)]))->assertSessionHasErrors('form');
        $this->post('/inscription', $this->form(['jeton' => $this->token(3 * 3600)]))->assertSessionHasErrors('form');
        $this->post('/inscription', $this->form(['jeton' => 'n-importe-quoi']))->assertSessionHasErrors('form');
        $this->assertSame(0, EnrolmentApplication::count());
    }

    public function test_disguised_or_oversized_files_are_rejected(): void
    {
        // Vrai fichier (type détecté sur le contenu, comme en production) : un script renommé en .pdf.
        $path = tempnam(sys_get_temp_dir(), 'ins');
        file_put_contents($path, '<?php system($_GET["c"]); ?>');
        $script = new UploadedFile($path, 'acte.pdf', 'application/pdf', null, true);
        $this->post('/inscription', $this->form(['documents' => ['acte_naissance' => $script]]))->assertSessionHasErrors('documents.acte_naissance');

        $big = UploadedFile::fake()->create('bulletin.pdf', 5000, 'application/pdf');
        $this->post('/inscription', $this->form(['documents' => ['bulletin' => $big]]))->assertSessionHasErrors('documents.bulletin');

        $this->assertSame(0, EnrolmentApplication::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->post('/inscription', $this->form(['guardian_phone' => '12345']))->assertSessionHasErrors('guardian_phone');
        $this->post('/inscription', $this->form(['consentement' => null]))->assertSessionHasErrors('consentement');
        $this->post('/inscription', $this->form(['desired_level' => 'Master']))->assertSessionHasErrors('desired_level');
        $past = SchoolYear::create(['label' => '2025-2026', 'starts_on' => '2025-10-01', 'ends_on' => '2026-07-31']);
        $this->post('/inscription', $this->form(['school_year_id' => $past->id]))->assertSessionHasErrors('school_year_id');
        $this->assertSame(0, EnrolmentApplication::count());
    }

    public function test_duplicate_submission_is_not_stored_twice(): void
    {
        $this->post('/inscription', $this->form())->assertRedirect(route('inscription.merci'));
        $this->post('/inscription', $this->form(['first_name' => ' mariama ']))->assertRedirect(route('inscription.merci'))->assertSessionMissing('reference');
        $this->assertSame(1, EnrolmentApplication::count());
    }

    public function test_pending_applications_per_phone_are_capped(): void
    {
        foreach (range(1, 5) as $i) {
            $this->application(['first_name' => "Enfant{$i}"]);
        }
        $this->post('/inscription', $this->form(['first_name' => 'Sixième']))->assertSessionHasErrors('guardian_phone');
        $this->assertSame(5, EnrolmentApplication::count());
    }

    public function test_public_form_is_rate_limited_per_ip(): void
    {
        foreach (range(1, 5) as $i) {
            $this->post('/inscription', $this->form(['first_name' => "Enfant{$i}", 'guardian_phone' => "77 000 00 0{$i}"]))->assertRedirect();
        }
        $this->post('/inscription', $this->form(['first_name' => 'Enfant6', 'guardian_phone' => '77 000 00 06']))->assertStatus(429);
        $this->assertSame(5, EnrolmentApplication::count());
    }

    // ---------------------------------------------------------------- Validation

    public function test_validation_creates_student_guardian_parent_account_and_registration_fee(): void
    {
        $application = $this->application();
        $secretariat = $this->staff();

        $this->actingAs($secretariat)->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000,
            'classroom_id' => $this->cp->id, 'guardian' => 'nouveau', 'guardian_email' => 'ndeye.gueye@exemple.test',
        ])->assertRedirect(route('admin.inscriptions.show', $application));

        $application->refresh();
        $this->assertSame(EnrolmentStatus::Validee, $application->status);
        $student = $application->student;
        $this->assertSame('BAO-26-0001', $student->matricule);
        $this->assertSame($this->cp->id, $student->classroom_id); // année en cours : classe immédiate
        $this->assertNotNull($application->applied_at);

        $guardian = $student->guardians()->first();
        $this->assertSame('77 318 52 40', $guardian->phone);
        $this->assertTrue((bool) $guardian->pivot->is_primary);
        $user = $guardian->user;
        $this->assertSame(Role::Parent, $user->role);
        $this->assertSame('ndeye.gueye@exemple.test', $user->email);

        $fee = $application->fee;
        $this->assertSame(FeeKind::Inscription, $fee->kind);
        $this->assertSame(20000, $fee->amount);
        $this->assertSame('2026-12-25', $fee->due_on->toDateString());

        $sms = OutboundMessage::where('purpose', 'inscription')->sole();
        $this->assertSame('77 318 52 40', $sms->recipient);
        $this->assertStringContainsString(Fcfa::format(20000).' FCFA', $sms->body);
        $this->assertStringContainsString('/activer-mon-compte/[masqué]', $sms->body); // jeton absent du journal

        // Le parent active son compte avec le lien reçu, puis voit son enfant et lui seul.
        $m = [1 => Password::broker('invitations')->createToken($user)];
        auth()->logout();
        $this->get('/activer-mon-compte/'.$m[1].'?email='.urlencode($user->email))->assertOk();
        $this->post('/activer-mon-compte', ['token' => $m[1], 'email' => $user->email, 'password' => 'teranga-2027', 'password_confirmation' => 'teranga-2027'])
            ->assertRedirect(route('login'));
        $this->post('/connexion', ['email' => $user->email, 'password' => 'teranga-2027'])->assertRedirect(route('parent.accueil'));
        $other = Student::factory()->create(['first_name' => 'Zeynab']);
        $this->get('/parent')->assertOk()->assertSee('Mariama')->assertDontSee('Zeynab')->assertSee(Fcfa::format(20000));
    }

    public function test_invitation_link_cannot_be_reused_or_forged(): void
    {
        $application = $this->application();
        $result = app(EnrolmentDecision::class)->approve($application, $this->cp, null, 'ndeye.gueye@exemple.test', $this->staff());
        preg_match('#/activer-mon-compte/([^?\s]+)#', $result['invitation'], $m);

        $this->post('/activer-mon-compte', ['token' => 'faux', 'email' => 'ndeye.gueye@exemple.test', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])->assertSessionHasErrors('email');
        $this->post('/activer-mon-compte', ['token' => $m[1], 'email' => 'ndeye.gueye@exemple.test', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])->assertRedirect(route('login'));
        $this->post('/activer-mon-compte', ['token' => $m[1], 'email' => 'ndeye.gueye@exemple.test', 'password' => 'pirate-123', 'password_confirmation' => 'pirate-123'])->assertSessionHasErrors('email');
    }

    public function test_validation_for_next_year_waits_for_the_new_school_year(): void
    {
        $next = app(SchoolYears::class)->prepareNext();
        $nextCp = $next->classrooms()->where('name', 'CP A')->firstOrFail();
        $application = $this->application([], $next);

        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => 'nouveau'])
            ->assertSessionHasErrors('classroom_id'); // classe d'une autre année
        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $nextCp->id, 'guardian' => 'nouveau'])->assertRedirect();

        $student = $application->fresh()->student;
        $this->assertSame('BAO-27-0001', $student->matricule);
        $this->assertNull($student->classroom_id);
        $this->assertNull($application->fresh()->applied_at);

        $this->artisan('jangpro:rentree', ['annee' => '2027-2028', '--force' => true])->assertSuccessful();
        $this->assertSame($nextCp->id, $student->fresh()->classroom_id);
        $this->assertTrue($next->fresh()->is_current);
        $this->assertFalse($this->year->fresh()->is_current);
    }

    public function test_existing_guardian_can_be_linked_so_siblings_share_one_account(): void
    {
        $sibling = Student::factory()->for($this->cp)->create(['first_name' => 'Ibou']);
        $parent = $this->parentOf($sibling);
        $guardian = $parent->guardian;
        $guardian->phone = '77 318 52 40';
        $guardian->save();
        $application = $this->application();

        $this->actingAs($this->staff())->get(route('admin.inscriptions.show', $application))->assertSee('Rattacher à')->assertSee('Ibou');
        // Un tuteur qui ne correspond pas au dossier ne peut pas être choisi.
        $stranger = Guardian::factory()->create();
        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => (string) $stranger->id])->assertStatus(422);

        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => (string) $guardian->id])->assertRedirect();

        $this->assertSame(1, User::where('role', 'parent')->count()); // pas de second compte
        $this->actingAs($parent)->get('/parent')->assertSee('Ibou')->assertSee('Mariama');
    }

    public function test_new_guardian_with_an_email_already_used_is_refused(): void
    {
        User::factory()->role(Role::Enseignant)->create(['email' => 'ndeye.gueye@exemple.test']);
        $application = $this->application();

        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => 'nouveau', 'guardian_email' => 'ndeye.gueye@exemple.test'])
            ->assertSessionHasErrors('guardian_email');
        $this->assertSame(EnrolmentStatus::EnAttente, $application->fresh()->status);
        $this->assertSame(0, Student::count());
    }

    public function test_an_application_is_decided_only_once(): void
    {
        $application = $this->application();
        $this->actingAs($this->staff())->post(route('admin.inscriptions.refuse', $application), ['decision_note' => 'Classe complète', 'notify' => '1'])->assertRedirect();

        $this->assertSame(EnrolmentStatus::Refusee, $application->fresh()->status);
        $sms = OutboundMessage::sole();
        $this->assertStringNotContainsString('complète', $sms->body); // le motif reste interne

        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), ['fee_amount' => 20000, 'classroom_id' => $this->cp->id, 'guardian' => 'nouveau'])->assertForbidden();
        $this->assertSame(0, Student::count());
    }

    public function test_registration_fee_is_collected_through_the_payments_module(): void
    {
        $application = $this->application();
        app(EnrolmentDecision::class)->approve($application, $this->cp, null, null, $this->staff());
        $student = $application->fresh()->student;

        // La facturation du mois ajoute la mensualité à côté des frais d'inscription.
        app(MonthlyInvoicer::class)->invoice(Carbon::today());
        $this->assertSame(1, Fee::tuition()->where('student_id', $student->id)->count());
        $this->assertSame(2, $student->fees()->count());

        $this->actingAs($this->staff())->get('/admin/paiements')->assertOk()->assertSee($student->last_name);
        $receipt = app(PaymentRecorder::class)->record($student, 20000, PaymentMethod::Especes);
        $this->assertTrue($application->fresh()->fee->isPaid());
        $this->actingAs($this->staff())->get(route('admin.receipts.show', $receipt))->assertOk()->assertSee("Frais d'inscription");

        $this->actingAs($this->staff(Role::Admin))->get('/admin')->assertOk()->assertSee('0 pré-inscription en attente');
    }

    public function test_staff_creates_reenrolment_files_for_a_class_without_duplicates(): void
    {
        $next = app(SchoolYears::class)->prepareNext();
        [$a, $b] = Student::factory()->for($this->cp)->count(2)->create();
        $staff = $this->staff();

        $this->actingAs($staff)->get('/admin/reinscriptions?classe='.$this->cp->id)->assertOk()->assertSee($a->last_name);
        $this->actingAs($staff)->post('/admin/reinscriptions', ['classe' => $this->cp->id, 'level' => 'CE1', 'students' => [$a->id, $b->id]])->assertRedirect();
        $this->actingAs($staff)->post('/admin/reinscriptions', ['classe' => $this->cp->id, 'level' => 'CE1', 'students' => [$a->id]])->assertRedirect();
        $this->assertSame(2, EnrolmentApplication::where('school_year_id', $next->id)->count());

        // Validation d'une réinscription : même élève, même matricule, frais de réinscription.
        $application = EnrolmentApplication::where('student_id', $a->id)->sole();
        $nextCe1 = Classroom::factory()->create(['school_year_id' => $next->id, 'name' => 'CE1 A', 'level' => 'CE1']);
        app(EnrolmentDecision::class)->approve($application, $nextCe1, null, null, $staff);
        $this->assertSame(1, Student::where('id', $a->id)->count());
        $this->assertSame(10000, $application->fresh()->fee->amount);
        $this->assertSame($this->cp->id, $a->fresh()->classroom_id); // reste en CP jusqu'à la rentrée
    }

    public function test_direction_sets_fees_per_year_and_level_and_validation_can_override(): void
    {
        $teacher = User::factory()->role(Role::Enseignant)->create();
        $this->actingAs($teacher)->get('/admin/inscriptions/frais')->assertForbidden();
        $this->actingAs($this->staff())->get('/admin/inscriptions/frais')->assertOk()->assertSee('Modifiable par la direction');
        $this->actingAs($this->staff())->post('/admin/inscriptions/frais', ['annee' => $this->year->id, 'fees' => ['CP' => ['new' => 1, 'reenrolment' => 1]]])->assertForbidden();

        $this->actingAs($this->staff(Role::Admin))->post('/admin/inscriptions/frais', [
            'annee' => $this->year->id, 'fees' => ['CP' => ['new' => 30000, 'reenrolment' => 12500]],
        ])->assertRedirect();
        $this->assertSame(30000, RegistrationFee::amountFor($this->year->id, 'CP', EnrolmentType::Nouvelle));
        $this->assertSame(12500, RegistrationFee::amountFor($this->year->id, 'CP', EnrolmentType::Reinscription));

        // La grille est reprise pour l'année suivante, puis ajustable séparément.
        $next = app(SchoolYears::class)->prepareNext();
        $this->assertSame(30000, RegistrationFee::amountFor($next->id, 'CP', EnrolmentType::Nouvelle));

        // Le montant prévu est proposé, et le secrétariat peut le changer pour ce dossier.
        $application = $this->application();
        $this->actingAs($this->staff())->get(route('admin.inscriptions.show', $application))->assertSee('value="30000"', false);
        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $application), [
            'classroom_id' => $this->cp->id, 'guardian' => 'nouveau', 'fee_amount' => 15000,
        ])->assertRedirect();
        $this->assertSame(15000, $application->fresh()->fee->amount);

        // 0 = aucun frais.
        $other = $this->application(['first_name' => 'Fatou', 'guardian_phone' => '78 000 00 02']);
        $this->actingAs($this->staff())->post(route('admin.inscriptions.approve', $other), [
            'classroom_id' => $this->cp->id, 'guardian' => 'nouveau', 'fee_amount' => 0,
        ])->assertRedirect();
        $this->assertNull($other->fresh()->fee_id);
    }

    public function test_dashboard_shows_pending_count_and_new_enrolment_button(): void
    {
        $this->application();
        $this->application(['first_name' => 'Fatou']);

        $this->actingAs($this->staff(Role::Admin))->get('/admin')->assertOk()
            ->assertSee('2 pré-inscriptions en attente')
            ->assertSee(route('admin.inscriptions.create'));
    }

    public function test_staff_counter_form_creates_application_without_email(): void
    {
        $data = $this->form(['guardian_email' => '', 'jeton' => null, 'consentement' => null]);

        $response = $this->actingAs($this->staff())->post(route('admin.inscriptions.store'), $data);
        $application = EnrolmentApplication::sole();
        $response->assertRedirect(route('admin.inscriptions.show', $application));
        $this->assertSame(EnrolmentSource::Secretariat, $application->source);
        $this->assertNull($application->guardian_email);
    }
}
