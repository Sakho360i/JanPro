<?php

namespace Tests\Feature;

use App\Enums\JustificationStatus;
use App\Enums\Role;
use App\Models\AbsenceJustification;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Module « Appel dématérialisé » : appel, SMS simulé aux parents, suivi et justification. */
class AttendanceModuleTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $classroom;

    private User $teacher;

    /** @var array<string, Student> */
    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 08:05:00'); // jeudi

        $this->classroom = Classroom::factory()->create(['name' => 'CM2 A']);
        $this->teacher = User::factory()->role(Role::Enseignant)->create();
        $this->teacher->classrooms()->attach($this->classroom);
        foreach (['aida' => ['Aïda', 'Badji', 'F'], 'rokhaya' => ['Rokhaya', 'Diatta', 'F'], 'ndeye' => ['Ndèye', 'Gaye', 'F'], 'pape' => ['Pape', 'Kane', 'M']] as $k => [$f, $l, $g]) {
            $this->s[$k] = Student::factory()->for($this->classroom)->create(['first_name' => $f, 'last_name' => $l, 'gender' => $g]);
            $guardian = Guardian::factory()->create(['phone' => '77 000 00 0'.count($this->s)]);
            $guardian->students()->attach($this->s[$k], ['is_primary' => true]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function statuses(array $overrides = []): array
    {
        $out = [];
        foreach ($this->s as $k => $st) {
            $out[$st->id] = $overrides[$k] ?? 'present';
        }

        return $out;
    }

    private function takeRoll(array $overrides = [], ?string $uuid = null, ?User $as = null, string $date = '2026-12-10')
    {
        return $this->actingAs($as ?? $this->teacher)->postJson(route('enseignant.appel.store', $this->classroom), [
            'date' => $date,
            'statuses' => $this->statuses($overrides),
            'client_uuid' => $uuid ?? (string) Str::uuid(),
            'taken_at' => '2026-12-10T08:04:00+00:00',
        ]);
    }

    private function parentOf(Student ...$children): User
    {
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make();
        $guardian->user_id = $user->id;
        $guardian->save();
        $guardian->students()->attach(collect($children)->pluck('id'));

        return $user;
    }

    private function absence(Student $student, string $status = 'absent'): AttendanceRecord
    {
        return AttendanceRecord::create(['student_id' => $student->id, 'date' => '2026-12-09', 'status' => $status]);
    }

    // ---------- Accès ----------

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('enseignant.appel.index'))->assertRedirect(route('login'));
        $this->get(route('enseignant.appel.show', $this->classroom))->assertRedirect(route('login'));
        $this->post(route('enseignant.appel.store', $this->classroom))->assertRedirect(route('login'));
        $this->get(route('admin.absences.index'))->assertRedirect(route('login'));
        $this->get(route('parent.absences.index'))->assertRedirect(route('login'));
    }

    public function test_only_teachers_of_the_class_can_open_and_submit_the_roll_call(): void
    {
        $this->actingAs($this->teacher)->get(route('enseignant.appel.index'))->assertOk()->assertSee('CM2 A');
        $this->actingAs($this->teacher)->get(route('enseignant.appel.show', $this->classroom))->assertOk()->assertSee('Rokhaya Diatta');

        $otherTeacher = User::factory()->role(Role::Enseignant)->create();
        $otherTeacher->classrooms()->attach(Classroom::factory()->create());
        $this->actingAs($otherTeacher)->get(route('enseignant.appel.index'))->assertOk()->assertDontSee('CM2 A');
        $this->actingAs($otherTeacher)->get(route('enseignant.appel.show', $this->classroom))->assertForbidden();
        $this->takeRoll(['rokhaya' => 'absent'], as: $otherTeacher)->assertForbidden();

        foreach ([Role::Admin, Role::Secretariat, Role::Parent] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get(route('enseignant.appel.show', $this->classroom))->assertForbidden();
            $this->takeRoll(['rokhaya' => 'absent'], as: $user)->assertForbidden();
        }

        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_disabled_teacher_account_is_refused(): void
    {
        $this->teacher->is_active = false;
        $this->teacher->save();

        // Session déjà ouverte : le compte est déconnecté à la requête suivante.
        $this->actingAs($this->teacher)->get(route('enseignant.appel.show', $this->classroom))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_student_from_another_class_cannot_be_slipped_into_the_roll_call(): void
    {
        $intruder = Student::factory()->create();
        $statuses = $this->statuses() + [$intruder->id => 'absent'];

        $this->actingAs($this->teacher)->postJson(route('enseignant.appel.store', $this->classroom), [
            'date' => '2026-12-10', 'statuses' => $statuses,
        ])->assertUnprocessable();

        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(0, OutboundMessage::count());
    }

    public function test_only_staff_see_the_absence_follow_up(): void
    {
        $this->actingAs(User::factory()->role(Role::Admin)->create())->get(route('admin.absences.index'))->assertOk();
        $this->actingAs(User::factory()->role(Role::Secretariat)->create())->get(route('admin.absences.index'))->assertOk();
        $this->actingAs($this->teacher)->get(route('admin.absences.index'))->assertForbidden();
        $this->actingAs($this->parentOf($this->s['aida']))->get(route('admin.absences.index'))->assertForbidden();
    }

    public function test_teachers_and_staff_cannot_use_the_parent_absence_pages(): void
    {
        $record = $this->absence($this->s['rokhaya']);
        $this->actingAs($this->teacher)->get(route('parent.absences.index'))->assertForbidden();
        foreach ([Role::Admin, Role::Enseignant] as $role) {
            $this->actingAs(User::factory()->role($role)->create())
                ->post(route('parent.absences.justify', $record), ['reason' => 'maladie'])->assertForbidden();
        }
        $this->assertSame(0, AbsenceJustification::count());
    }

    // ---------- Appel et SMS aux parents ----------

    public function test_roll_call_records_statuses_and_warns_parents_of_absent_and_late_students(): void
    {
        $this->takeRoll(['rokhaya' => 'absent', 'ndeye' => 'retard'])
            ->assertOk()
            ->assertJson(['ok' => true, 'present' => 2, 'absent' => 1, 'late' => 1, 'notified' => 2, 'replayed' => false]);

        $session = AttendanceSession::sole();
        $this->assertSame($this->teacher->id, $session->taken_by);
        $this->assertSame('08:04', $session->taken_at->format('H:i')); // heure du téléphone
        $this->assertSame(4, AttendanceRecord::where('attendance_session_id', $session->id)->count());

        $messages = OutboundMessage::orderBy('id')->get();
        $this->assertCount(2, $messages);
        $this->assertSame(['absence', 'absence'], $messages->pluck('purpose')->all());
        $this->assertSame([$this->s['rokhaya']->id, $this->s['ndeye']->id], $messages->pluck('student_id')->all());
        $this->assertStringContainsString('Rokhaya Diatta (CM2 A) est absente ce jeudi 10 décembre', $messages[0]->body);
        $this->assertStringContainsString('est arrivée en retard', $messages[1]->body);
        $this->assertSame('simule', $messages[0]->status);
    }

    public function test_replaying_the_same_offline_submission_changes_nothing(): void
    {
        $uuid = (string) Str::uuid();
        $this->takeRoll(['rokhaya' => 'absent'], $uuid)->assertOk();
        $this->takeRoll(['rokhaya' => 'absent'], $uuid)->assertOk()->assertJson(['replayed' => true, 'absent' => 1, 'notified' => 0])
            ->assertJsonPath('message', 'Appel de la CM2 A enregistré : 3 présents, 1 absent, 0 retard. Cet appel avait déjà été reçu.');

        $this->assertSame(1, AttendanceSession::count());
        $this->assertSame(4, AttendanceRecord::count());
        $this->assertSame(1, OutboundMessage::count());
    }

    public function test_correcting_the_roll_call_only_warns_newly_absent_students(): void
    {
        $this->takeRoll(['rokhaya' => 'absent'])->assertOk();
        $this->takeRoll(['rokhaya' => 'absent', 'pape' => 'absent'])->assertOk()->assertJson(['absent' => 2, 'notified' => 1]);

        $this->assertSame(1, AttendanceSession::count());
        $this->assertSame(2, OutboundMessage::count());
        $this->assertSame($this->s['pape']->id, OutboundMessage::latest('id')->first()->student_id);
    }

    public function test_offline_roll_call_from_yesterday_is_accepted_but_not_too_old_or_future(): void
    {
        $this->takeRoll(['rokhaya' => 'absent'], date: '2026-12-09')->assertOk();
        $this->assertSame('2026-12-09', AttendanceSession::sole()->date->toDateString());
        // taken_at d'un autre jour : on retient 8 h le jour de l'appel.
        $this->assertSame('2026-12-09 08:00', AttendanceSession::sole()->taken_at->format('Y-m-d H:i'));

        $this->takeRoll(date: '2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->takeRoll(date: '2026-12-11')->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->assertSame(1, AttendanceSession::count());
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->takeRoll(['rokhaya' => 'en_vacances'])->assertUnprocessable();
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_classic_form_submission_redirects_with_summary(): void
    {
        $this->actingAs($this->teacher)->post(route('enseignant.appel.store', $this->classroom), [
            'date' => '2026-12-10', 'statuses' => $this->statuses(['rokhaya' => 'absent']),
        ])->assertRedirect(route('enseignant.appel.index'))->assertSessionHas('status');

        $this->actingAs($this->teacher)->get(route('enseignant.appel.index'))->assertSee('Fait à 8 h 05');
    }

    public function test_roll_call_page_is_csp_friendly_and_registers_the_service_worker(): void
    {
        $html = $this->actingAs($this->teacher)->get(route('enseignant.appel.show', $this->classroom))->assertOk()->getContent();

        $this->assertStringContainsString('js/appel.js', $html);
        $this->assertStringContainsString('sw.js', $html);
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $html, 'Pas de script en ligne (CSP).');
        $this->assertDoesNotMatchRegularExpression('/\sstyle=/i', $html, 'Pas de style en ligne (CSP).');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('js/appel.js'));
    }

    // ---------- Suivi direction ----------

    public function test_staff_follow_up_shows_class_status_and_today_absences(): void
    {
        $other = Classroom::factory()->create(['name' => '6e B']);
        $this->takeRoll(['rokhaya' => 'absent', 'ndeye' => 'retard'])->assertOk();

        $this->actingAs(User::factory()->role(Role::Admin)->create())->get(route('admin.absences.index'))
            ->assertOk()
            ->assertSee('Rokhaya Diatta')
            ->assertSee('Ndèye Gaye')
            ->assertDontSee('Aïda Badji')
            ->assertSee('6e B')
            ->assertSee('Pas encore fait')
            ->assertSee('SMS à 8 h 05');
    }

    public function test_staff_review_justifications_but_teachers_and_parents_cannot(): void
    {
        $record = $this->absence($this->s['rokhaya']);
        $parent = $this->parentOf($this->s['rokhaya']);
        $this->actingAs($parent)->post(route('parent.absences.justify', $record), ['reason' => 'maladie', 'comment' => 'Fièvre'])->assertRedirect();

        $this->actingAs($this->teacher)->post(route('admin.absences.review', $record), ['decision' => 'acceptee'])->assertForbidden();
        $this->actingAs($parent)->post(route('admin.absences.review', $record), ['decision' => 'acceptee'])->assertForbidden();
        $this->assertSame(JustificationStatus::EnAttente, $record->justification()->first()->status);

        $secretary = User::factory()->role(Role::Secretariat)->create();
        $this->actingAs($secretary)->get(route('admin.absences.index'))->assertSee('Fièvre');
        $this->actingAs($secretary)->post(route('admin.absences.review', $record), ['decision' => 'acceptee'])->assertRedirect();

        $j = $record->justification()->first();
        $this->assertSame(JustificationStatus::Acceptee, $j->status);
        $this->assertSame($secretary->id, $j->reviewed_by);
    }

    public function test_review_needs_an_existing_justification_and_a_valid_decision(): void
    {
        $record = $this->absence($this->s['rokhaya']);
        $admin = User::factory()->role(Role::Admin)->create();
        $this->actingAs($admin)->post(route('admin.absences.review', $record), ['decision' => 'acceptee'])->assertForbidden();

        AbsenceJustification::forceCreate(['attendance_record_id' => $record->id, 'reason' => 'maladie', 'status' => 'en_attente']);
        $this->actingAs($admin)->post(route('admin.absences.review', $record), ['decision' => 'en_attente'])->assertSessionHasErrors('decision');
    }

    // ---------- Côté parent ----------

    public function test_parent_sees_and_justifies_only_own_children_absences(): void
    {
        $mine = $this->absence($this->s['rokhaya']);
        $theirs = $this->absence($this->s['pape']);
        $parent = $this->parentOf($this->s['rokhaya']);

        $this->actingAs($parent)->get(route('parent.absences.index'))
            ->assertOk()->assertSee('Rokhaya')->assertDontSee('Pape')->assertSee('Justifier');

        $this->actingAs($parent)->post(route('parent.absences.justify', $theirs), ['reason' => 'maladie'])->assertForbidden();
        $this->actingAs($parent)->post(route('parent.absences.justify', $mine), ['reason' => 'maladie', 'comment' => 'Paludisme'])
            ->assertRedirect(route('parent.absences.index'));

        $j = AbsenceJustification::sole();
        $this->assertSame($mine->id, $j->attendance_record_id);
        $this->assertSame(JustificationStatus::EnAttente, $j->status);
        $this->assertSame($parent->id, $j->submitted_by);
    }

    public function test_parent_cannot_set_the_decision_or_justify_a_present_day(): void
    {
        $present = $this->absence($this->s['rokhaya'], 'present');
        $absent = AttendanceRecord::create(['student_id' => $this->s['rokhaya']->id, 'date' => '2026-12-08', 'status' => 'absent']);
        $parent = $this->parentOf($this->s['rokhaya']);

        $this->actingAs($parent)->post(route('parent.absences.justify', $present), ['reason' => 'maladie'])->assertForbidden();

        $this->actingAs($parent)->post(route('parent.absences.justify', $absent), ['reason' => 'maladie', 'status' => 'acceptee', 'reviewed_by' => $parent->id]);
        $j = AbsenceJustification::sole();
        $this->assertSame(JustificationStatus::EnAttente, $j->status);
        $this->assertNull($j->reviewed_by);

        $this->actingAs($parent)->post(route('parent.absences.justify', $absent), ['reason' => 'inventé'])->assertSessionHasErrors('reason');
    }

    public function test_refused_justification_can_be_resent_but_accepted_one_is_locked(): void
    {
        $record = $this->absence($this->s['rokhaya']);
        $parent = $this->parentOf($this->s['rokhaya']);
        $this->actingAs($parent)->post(route('parent.absences.justify', $record), ['reason' => 'transport']);

        $j = AbsenceJustification::sole();
        $j->status = JustificationStatus::Refusee;
        $j->save();
        $this->actingAs($parent)->post(route('parent.absences.justify', $record), ['reason' => 'maladie'])->assertRedirect();
        $this->assertSame(JustificationStatus::EnAttente, $j->fresh()->status);

        $j->status = JustificationStatus::Acceptee;
        $j->save();
        $this->actingAs($parent)->post(route('parent.absences.justify', $record), ['reason' => 'autre'])->assertForbidden();
        $this->assertSame(1, AbsenceJustification::count());
    }

    public function test_parent_home_links_today_absence_to_justification(): void
    {
        AttendanceRecord::create(['student_id' => $this->s['rokhaya']->id, 'date' => '2026-12-10', 'status' => 'absent']);
        $parent = $this->parentOf($this->s['rokhaya']);

        $this->actingAs($parent)->get(route('parent.accueil'))
            ->assertOk()->assertSee('Absente')->assertSee(route('parent.absences.index'));
    }

    public function test_teacher_never_sees_justification_reasons(): void
    {
        $record = $this->absence($this->s['rokhaya']);
        AbsenceJustification::forceCreate(['attendance_record_id' => $record->id, 'reason' => 'maladie', 'comment' => 'Paludisme', 'status' => 'en_attente']);

        $this->actingAs($this->teacher)->get(route('enseignant.appel.show', $this->classroom))->assertDontSee('Paludisme');
        $this->actingAs($this->teacher)->get(route('students.show', $this->s['rokhaya']))->assertDontSee('Paludisme');
    }
}
