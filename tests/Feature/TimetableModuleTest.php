<?php

namespace Tests\Feature;

use App\Enums\Cycle;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Guardian;
use App\Models\Room;
use App\Models\Student;
use App\Models\Subject;
use App\Models\TimetableSlot;
use App\Models\User;
use App\Services\Timetable\Timetable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Module « Emplois du temps » : grille par classe sans conflit, vues enseignant et parent. */
class TimetableModuleTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $quatrieme;

    private Classroom $troisieme;

    private User $admin;

    private User $secretariat;

    private User $toure;

    private User $faye;

    private Subject $maths;

    private Subject $francais;

    private Room $salle1;

    private Room $salle2;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 09:30:00'); // jeudi

        $this->quatrieme = Classroom::factory()->create(['name' => '4e B', 'level' => '4e', 'cycle' => Cycle::College]);
        $this->troisieme = Classroom::factory()->create(['name' => '3e A', 'level' => '3e', 'cycle' => Cycle::College]);
        $this->admin = User::factory()->role(Role::Admin)->create();
        $this->secretariat = User::factory()->role(Role::Secretariat)->create();
        $this->toure = User::factory()->role(Role::Enseignant)->create(['name' => 'Mme Touré']);
        $this->faye = User::factory()->role(Role::Enseignant)->create(['name' => 'Mme Faye']);
        $this->maths = Subject::create(['name' => 'Mathématiques', 'position' => 1]);
        $this->francais = Subject::create(['name' => 'Français', 'position' => 2]);
        foreach ([$this->quatrieme, $this->troisieme] as $class) {
            $cs = new ClassroomSubject(['classroom_id' => $class->id, 'subject_id' => $this->maths->id, 'coefficient' => 4]);
            $cs->teacher_id = $this->toure->id;
            $cs->save();
            $cs = new ClassroomSubject(['classroom_id' => $class->id, 'subject_id' => $this->francais->id, 'coefficient' => 4]);
            $cs->teacher_id = $this->faye->id;
            $cs->save();
        }
        $this->salle1 = Room::create(['name' => 'Salle 1']);
        $this->salle2 = Room::create(['name' => 'Salle 2']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function place(Classroom $class, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->admin)->from(route('admin.emplois.classe', [$class, 'jour' => $data['jour'] ?? 1, 'creneau' => $data['creneau'] ?? 1]))
            ->post(route('admin.emplois.classe.save', $class), $data + ['jour' => 1, 'creneau' => 1, 'duree' => 1, 'matiere' => $this->maths->id, 'enseignant' => 'matiere', 'salle' => $this->salle1->id]);
    }

    // --- Accès ---------------------------------------------------------------

    public function test_staff_pages_are_reserved_to_admin_and_secretariat(): void
    {
        $this->get(route('admin.emplois.index'))->assertRedirect(route('login'));
        $parent = User::factory()->role(Role::Parent)->create();
        foreach ([$this->toure, $parent] as $user) {
            $this->actingAs($user)->get(route('admin.emplois.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.emplois.classe', $this->quatrieme))->assertForbidden();
            $this->actingAs($user)->post(route('admin.emplois.classe.save', $this->quatrieme), [])->assertForbidden();
        }
        foreach ([$this->admin, $this->secretariat] as $user) {
            $this->actingAs($user)->get(route('admin.emplois.index'))->assertOk()->assertSee('4e B');
            $this->actingAs($user)->get(route('admin.emplois.classe', [$this->quatrieme, 'jour' => 1, 'creneau' => 1]))->assertOk()->assertSee('Placer le cours');
            $this->actingAs($user)->get(route('admin.emplois.enseignants'))->assertOk()->assertSee('Mme Touré');
            $this->actingAs($user)->get(route('admin.emplois.salles'))->assertOk()->assertSee('Salle 1');
        }
        $this->actingAs($this->parent())->get(route('enseignant.emploi'))->assertForbidden();
        $this->actingAs($this->toure)->get(route('parent.emploi'))->assertForbidden();
    }

    // --- Saisie et conflits --------------------------------------------------

    public function test_placing_a_lesson_uses_the_subject_teacher_by_default(): void
    {
        $this->place($this->quatrieme, ['jour' => 1, 'creneau' => 1], $this->secretariat)
            ->assertRedirect(route('admin.emplois.classe', $this->quatrieme))
            ->assertSessionHas('status', 'Mathématiques placé le lundi, 8 h – 9 h avec Mme Touré.');

        $slot = TimetableSlot::sole();
        $this->assertSame([1, 1, $this->maths->id, $this->toure->id, $this->salle1->id, $this->secretariat->id],
            [$slot->weekday, $slot->period, $slot->subject_id, $slot->teacher_id, $slot->room_id, $slot->updated_by]);

        // Re-saisir le même créneau remplace la séance.
        $this->place($this->quatrieme, ['matiere' => $this->francais->id, 'enseignant' => 'aucun', 'salle' => '']);
        $slot = TimetableSlot::sole();
        $this->assertSame([$this->francais->id, null, null], [$slot->subject_id, $slot->teacher_id, $slot->room_id]);
    }

    public function test_a_teacher_cannot_be_in_two_classes_at_once(): void
    {
        $this->place($this->quatrieme, ['jour' => 2, 'creneau' => 3]);
        $this->place($this->troisieme, ['jour' => 2, 'creneau' => 3, 'salle' => $this->salle2->id])
            ->assertSessionHasErrors(['creneau' => 'Mme Touré a déjà cours en 4e B le mardi de 10 h 15 à 11 h 15.']);
        $this->assertSame(1, TimetableSlot::count());

        // Le panneau de saisie signale l'enseignant occupé.
        $this->actingAs($this->admin)->get(route('admin.emplois.classe', [$this->troisieme, 'jour' => 2, 'creneau' => 3]))
            ->assertSee('Mme Touré — occupé (4e B)');

        // Avec un autre enseignant, c'est accepté.
        $this->place($this->troisieme, ['jour' => 2, 'creneau' => 3, 'salle' => $this->salle2->id, 'enseignant' => (string) $this->faye->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, TimetableSlot::count());
    }

    public function test_a_room_cannot_host_two_classes_at_once(): void
    {
        $this->place($this->quatrieme, ['jour' => 1, 'creneau' => 1]);
        $this->place($this->troisieme, ['jour' => 1, 'creneau' => 1, 'matiere' => $this->francais->id])
            ->assertSessionHasErrors(['creneau' => 'La salle « Salle 1 » est déjà occupée par la 4e B le lundi de 8 h à 9 h.']);
        $this->assertSame(1, TimetableSlot::count());
    }

    public function test_two_hour_lessons_stay_within_a_half_day_and_are_checked_on_both_hours(): void
    {
        $this->place($this->quatrieme, ['jour' => 4, 'creneau' => 2, 'duree' => 2])->assertSessionHasNoErrors();
        $this->assertSame([2, 3], TimetableSlot::orderBy('period')->pluck('period')->all());

        // 12 h 15 : rien après dans la matinée.
        $this->place($this->quatrieme, ['jour' => 4, 'creneau' => 4, 'duree' => 2])->assertSessionHasErrors('duree');

        // Conflit sur la deuxième heure seulement.
        $this->place($this->troisieme, ['jour' => 4, 'creneau' => 1, 'duree' => 2, 'salle' => $this->salle2->id])
            ->assertSessionHasErrors(['creneau' => 'Mme Touré a déjà cours en 4e B le jeudi de 9 h à 10 h.']);
        $this->assertSame(2, TimetableSlot::count());
    }

    public function test_closed_slots_and_foreign_subjects_are_refused(): void
    {
        // Mercredi après-midi : pas de cours.
        $this->place($this->quatrieme, ['jour' => 3, 'creneau' => 5])->assertSessionHasErrors('creneau');
        $svt = Subject::create(['name' => 'Espagnol', 'position' => 9]);
        $this->place($this->quatrieme, ['matiere' => $svt->id])->assertSessionHasErrors('matiere');
        $this->place($this->quatrieme, ['enseignant' => (string) $this->admin->id])->assertSessionHasErrors('enseignant');
        $this->assertSame(0, TimetableSlot::count());
    }

    public function test_saturday_morning_is_optional_and_hidden_until_used(): void
    {
        $this->place($this->quatrieme, ['jour' => 6, 'creneau' => 5])->assertSessionHasErrors('creneau'); // samedi après-midi
        $this->actingAs($this->admin)->get(route('admin.emplois.classe', $this->quatrieme))->assertSee('Samedi')->assertSee('facultatif');

        $this->place($this->quatrieme, ['jour' => 1, 'creneau' => 1]);
        $this->actingAs($this->toure)->get(route('enseignant.emploi'))->assertOk()->assertDontSee('Samedi');
        $parent = $this->parent();
        $this->actingAs($parent)->get(route('parent.emploi'))->assertDontSee('Samedi');

        $this->place($this->quatrieme, ['jour' => 6, 'creneau' => 1])->assertSessionHasNoErrors();
        $this->actingAs($this->toure)->get(route('enseignant.emploi'))->assertSee('Samedi');
        $this->actingAs($parent)->get(route('parent.emploi'))->assertSee('Samedi');
    }

    public function test_removing_a_lesson_and_deleting_a_room(): void
    {
        $this->place($this->quatrieme, ['jour' => 5, 'creneau' => 6]);
        $this->place($this->quatrieme, ['jour' => 5, 'creneau' => 5]);
        $this->actingAs($this->admin)->post(route('admin.emplois.classe.destroy', $this->quatrieme), ['jour' => 5, 'creneau' => 6])
            ->assertSessionHas('status', 'Séance du vendredi de 16 h à 17 h retirée.');
        $this->assertSame([5], TimetableSlot::pluck('period')->all());

        $this->actingAs($this->secretariat)->post(route('admin.emplois.salles.destroy', $this->salle1))->assertRedirect(route('admin.emplois.salles'));
        $this->assertNull(TimetableSlot::sole()->room_id);

        $this->actingAs($this->admin)->post(route('admin.emplois.salles.store'), ['name' => 'Laboratoire', 'capacity' => 30])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.emplois.salles.store'), ['name' => 'Laboratoire'])->assertSessionHasErrors('name');
    }

    // --- Vues enseignant et parent -------------------------------------------

    public function test_teacher_sees_only_their_own_lessons(): void
    {
        $this->place($this->quatrieme, ['jour' => 4, 'creneau' => 1]);
        $this->place($this->troisieme, ['jour' => 4, 'creneau' => 2, 'matiere' => $this->francais->id, 'salle' => $this->salle2->id]);

        $this->actingAs($this->toure)->get(route('enseignant.emploi'))->assertOk()
            ->assertSee('Mon emploi du temps')->assertSee('4e B')->assertDontSee('3e A')->assertSee('1 h par semaine');
        $this->actingAs($this->admin)->get(route('admin.emplois.enseignant', $this->faye))->assertOk()->assertSee('3e A');
        $this->actingAs($this->admin)->get(route('admin.emplois.enseignant', $this->admin))->assertNotFound();
    }

    public function test_parent_sees_the_timetable_of_their_child_class_only(): void
    {
        $this->place($this->quatrieme, ['jour' => 1, 'creneau' => 1]);
        $this->place($this->troisieme, ['jour' => 1, 'creneau' => 2, 'matiere' => $this->francais->id, 'salle' => $this->salle2->id]);
        $parent = $this->parent();

        $this->actingAs($parent)->get(route('parent.emploi'))->assertOk()
            ->assertSee('Moussa · 4e B')->assertSee('Mathématiques')->assertSee('Mme Touré')->assertSee('8 h – 9 h')
            ->assertDontSee('Salle 2');
        $this->actingAs($parent)->get(route('parent.accueil'))->assertSee(route('parent.emploi'));
    }

    public function test_grid_merges_consecutive_hours_of_the_same_lesson(): void
    {
        $this->place($this->quatrieme, ['jour' => 1, 'creneau' => 3, 'duree' => 2]);
        $grid = Timetable::grid($this->quatrieme->timetableSlots()->get());
        $this->assertSame(2, $grid[1][3]['span']);
        $this->assertTrue($grid[1][4]['hidden']);
        $this->assertFalse($grid[3][5]['open']);
    }

    private function parent(): User
    {
        $parent = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make(['phone' => '76 220 51 19']);
        $guardian->user_id = $parent->id;
        $guardian->save();
        $guardian->students()->attach(Student::factory()->for($this->quatrieme)->create(['first_name' => 'Moussa'])->id, ['is_primary' => true]);

        return $parent;
    }
}
