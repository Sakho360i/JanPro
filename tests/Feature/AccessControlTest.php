<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Classroom;
use App\Models\Fee;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Droits stricts par rôle : chaque refus attendu est vérifié. */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private function parentOf(Student ...$children): User
    {
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make();
        $guardian->user_id = $user->id;
        $guardian->save();
        $guardian->students()->attach(collect($children)->pluck('id'));

        return $user;
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $student = Student::factory()->create();

        $this->get('/admin')->assertRedirect(route('login'));
        $this->get('/eleves')->assertRedirect(route('login'));
        $this->get(route('students.show', $student))->assertRedirect(route('login'));
        $this->get('/parent')->assertRedirect(route('login'));
    }

    public function test_only_staff_can_open_admin_dashboard(): void
    {
        $this->actingAs(User::factory()->role(Role::Admin)->create())->get('/admin')->assertOk();
        $this->actingAs(User::factory()->role(Role::Secretariat)->create())->get('/admin')->assertOk();
        $this->actingAs(User::factory()->role(Role::Enseignant)->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Parent)->create())->get('/admin')->assertForbidden();
    }

    public function test_parent_sees_only_own_children(): void
    {
        $mine = Student::factory()->create(['first_name' => 'Awa']);
        $other = Student::factory()->create(['first_name' => 'Zeynab']);
        $parent = $this->parentOf($mine);

        $this->actingAs($parent)->get('/parent')->assertOk()->assertSee('Awa')->assertDontSee('Zeynab');
        $this->actingAs($parent)->get(route('students.show', $mine))->assertOk();
        $this->actingAs($parent)->get(route('students.show', $other))->assertForbidden();
        $this->actingAs($parent)->get('/eleves')->assertForbidden();
    }

    public function test_parent_without_children_sees_nothing(): void
    {
        Student::factory()->create(['first_name' => 'Zeynab']);
        $parent = User::factory()->role(Role::Parent)->create();

        $this->actingAs($parent)->get('/parent')->assertOk()->assertDontSee('Zeynab');
    }

    public function test_teacher_sees_only_students_of_own_classes(): void
    {
        $mine = Classroom::factory()->create();
        $inClass = Student::factory()->for($mine)->create(['last_name' => 'Dansaclasse']);
        $outside = Student::factory()->create(['last_name' => 'Horsclasse']);
        $teacher = User::factory()->role(Role::Enseignant)->create();
        $teacher->classrooms()->attach($mine);

        $this->actingAs($teacher)->get('/eleves')->assertOk()->assertSee('Dansaclasse')->assertDontSee('Horsclasse');
        $this->actingAs($teacher)->get(route('students.show', $inClass))->assertOk();
        $this->actingAs($teacher)->get(route('students.show', $outside))->assertForbidden();
    }

    public function test_guardian_phone_and_fees_are_hidden_from_teachers(): void
    {
        $class = Classroom::factory()->create();
        $student = Student::factory()->for($class)->create();
        $guardian = Guardian::factory()->create(['phone' => '77 000 11 22']);
        $guardian->students()->attach($student);
        $teacher = User::factory()->role(Role::Enseignant)->create();
        $teacher->classrooms()->attach($class);

        $this->actingAs($teacher)->get(route('students.show', $student))->assertOk()->assertDontSee('77 000 11 22');
        $this->actingAs(User::factory()->role(Role::Secretariat)->create())
            ->get(route('students.show', $student))->assertOk()->assertSee('77 000 11 22');
    }

    public function test_only_staff_can_send_payment_reminders(): void
    {
        $student = Student::factory()->create();
        $fee = Fee::create(['student_id' => $student->id, 'period' => '2026-11', 'amount' => 25000, 'due_on' => '2026-11-15']);
        $parent = $this->parentOf($student);

        $this->actingAs($parent)->post(route('admin.fees.remind', $fee))->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Enseignant)->create())->post(route('admin.fees.remind', $fee))->assertForbidden();
        $this->assertDatabaseCount('payment_reminders', 0);

        $this->actingAs(User::factory()->role(Role::Secretariat)->create())
            ->from('/admin')->post(route('admin.fees.remind', $fee))->assertRedirect('/admin');
        $this->assertDatabaseCount('payment_reminders', 1);
    }

    public function test_role_cannot_be_mass_assigned(): void
    {
        $user = new User(['name' => 'X', 'email' => 'x@baobabs.test', 'password' => 'secret-password', 'role' => 'admin']);

        $this->assertNull($user->role);
    }

    public function test_responses_carry_security_headers(): void
    {
        $this->actingAs(User::factory()->role(Role::Admin)->create())->get('/admin')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
