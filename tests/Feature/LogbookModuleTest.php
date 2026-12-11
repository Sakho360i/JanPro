<?php

namespace Tests\Feature;

use App\Enums\Cycle;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Guardian;
use App\Models\LessonEntry;
use App\Models\LogbookVisa;
use App\Models\Student;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Module « Cahier de textes » : séances, travail à faire, vue parent, contrôle et visa. */
class LogbookModuleTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $cm2;

    private Classroom $quatrieme;

    private User $teacher;

    private User $otherTeacher;

    private User $admin;

    private User $secretariat;

    private User $parent;

    private Student $awa;

    private ClassroomSubject $maths;

    private ClassroomSubject $francais;

    private ClassroomSubject $maths4B;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 11:30:00'); // jeudi

        $this->cm2 = Classroom::factory()->create(['name' => 'CM2 A']);
        $this->quatrieme = Classroom::factory()->create(['name' => '4e B', 'level' => '4e', 'cycle' => Cycle::College, 'monthly_fee' => 35000]);
        $this->teacher = User::factory()->role(Role::Enseignant)->create(['name' => 'M. Sène']);
        $this->otherTeacher = User::factory()->role(Role::Enseignant)->create(['name' => 'Mme Touré']);
        $this->admin = User::factory()->role(Role::Admin)->create();
        $this->secretariat = User::factory()->role(Role::Secretariat)->create();

        $this->maths = $this->assign($this->cm2, 'Mathématiques', $this->teacher);
        $this->francais = $this->assign($this->cm2, 'Français', $this->teacher);
        $this->maths4B = $this->assign($this->quatrieme, 'Mathématiques', $this->otherTeacher);

        $this->awa = Student::factory()->for($this->cm2)->create(['first_name' => 'Awa', 'last_name' => 'Ndiaye']);
        $this->parent = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make();
        $guardian->user_id = $this->parent->id;
        $guardian->save();
        $guardian->students()->attach($this->awa, ['is_primary' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function assign(Classroom $classroom, string $subject, ?User $teacher): ClassroomSubject
    {
        $cs = new ClassroomSubject(['classroom_id' => $classroom->id, 'subject_id' => Subject::firstOrCreate(['name' => $subject])->id, 'coefficient' => 1]);
        $cs->teacher_id = $teacher?->id;
        $cs->save();

        return $cs;
    }

    private function entry(ClassroomSubject $cs, string $heldOn, array $attrs = []): LessonEntry
    {
        $e = new LessonEntry(array_merge(['held_on' => $heldOn, 'title' => 'Séance'], $attrs));
        $e->classroom_subject_id = $cs->id;
        $e->created_by = $cs->teacher_id;
        $e->save();

        return $e;
    }

    // --- Accès ---------------------------------------------------------------

    public function test_pages_are_reserved_to_their_roles(): void
    {
        $this->get(route('enseignant.cahier.index'))->assertRedirect(route('login'));
        foreach ([$this->admin, $this->secretariat, $this->parent] as $user) {
            $this->actingAs($user)->get(route('enseignant.cahier.index'))->assertForbidden();
        }
        foreach ([$this->teacher, $this->parent] as $user) {
            $this->actingAs($user)->get(route('admin.cahier.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.cahier.show', $this->cm2))->assertForbidden();
        }
        foreach ([$this->teacher, $this->admin] as $user) {
            $this->actingAs($user)->get(route('parent.devoirs'))->assertForbidden();
        }
        $this->actingAs($this->teacher)->get(route('enseignant.cahier.index'))->assertOk()->assertSee('CM2 A · Mathématiques');
        $this->actingAs($this->secretariat)->get(route('admin.cahier.index'))->assertOk()->assertSee('CM2 A');
        $this->actingAs($this->parent)->get(route('parent.devoirs'))->assertOk()->assertSee('Awa');
    }

    // --- Saisie enseignant ---------------------------------------------------

    public function test_teacher_records_a_lesson_with_homework(): void
    {
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), [
            'assignment' => $this->maths->id,
            'held_on' => '2026-12-10',
            'title' => 'Les fractions décimales',
            'content' => 'Écriture fractionnaire.',
            'homework_kind' => 'exercices',
            'homework' => 'Exercices 4 et 5 page 52',
            'homework_due_on' => '2026-12-12',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $entry = LessonEntry::sole();
        $this->assertSame($this->maths->id, $entry->classroom_subject_id);
        $this->assertSame($this->teacher->id, $entry->created_by);
        $this->assertSame('2026-12-12', $entry->homework_due_on->toDateString());
    }

    public function test_lesson_without_homework_is_accepted_and_partial_homework_is_refused(): void
    {
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), [
            'assignment' => $this->francais->id, 'held_on' => '2026-12-09', 'title' => 'Lecture suivie',
        ])->assertSessionHasNoErrors();
        $this->assertNull(LessonEntry::sole()->homework_due_on);

        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), [
            'assignment' => $this->francais->id, 'held_on' => '2026-12-10', 'title' => 'Dictée', 'homework' => 'Apprendre les mots',
        ])->assertSessionHasErrors(['homework_kind', 'homework_due_on']);
    }

    public function test_dates_are_checked(): void
    {
        $base = ['assignment' => $this->maths->id, 'title' => 'Séance'];
        // Pas de séance à l'avance, ni trop ancienne.
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), $base + ['held_on' => '2026-12-11'])->assertSessionHasErrors('held_on');
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), $base + ['held_on' => '2026-11-20'])->assertSessionHasErrors('held_on');
        // Travail à rendre après la séance.
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), $base + [
            'held_on' => '2026-12-10', 'homework_kind' => 'lecon', 'homework' => 'Leçon', 'homework_due_on' => '2026-12-10',
        ])->assertSessionHasErrors('homework_due_on');
        $this->assertSame(0, LessonEntry::count());
    }

    public function test_teacher_cannot_write_in_a_subject_not_assigned_to_them(): void
    {
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), [
            'assignment' => $this->maths4B->id, 'held_on' => '2026-12-10', 'title' => 'Thalès',
        ])->assertForbidden();

        $theirs = $this->entry($this->maths4B, '2026-12-09');
        $this->actingAs($this->teacher)->get(route('enseignant.cahier.edit', $theirs))->assertForbidden();
        $this->actingAs($this->teacher)->put(route('enseignant.cahier.update', $theirs), ['held_on' => '2026-12-09', 'title' => 'X'])->assertForbidden();
        $this->actingAs($this->teacher)->delete(route('enseignant.cahier.destroy', $theirs))->assertForbidden();
        $this->assertSame('Séance', $theirs->fresh()->title);
    }

    public function test_teacher_edits_and_deletes_own_lesson(): void
    {
        $e = $this->entry($this->maths, '2026-12-08');
        $this->actingAs($this->teacher)->get(route('enseignant.cahier.edit', $e))->assertOk();
        $this->actingAs($this->teacher)->put(route('enseignant.cahier.update', $e), [
            'held_on' => '2026-12-08', 'title' => 'Périmètre du rectangle', 'homework_kind' => 'lecon', 'homework' => 'Apprendre la formule', 'homework_due_on' => '2026-12-14',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Périmètre du rectangle', $e->fresh()->title);

        $this->actingAs($this->teacher)->delete(route('enseignant.cahier.destroy', $e))->assertRedirect();
        $this->assertSame(0, LessonEntry::count());
    }

    // --- Visa de la direction -------------------------------------------------

    public function test_only_the_director_signs_and_a_signed_week_is_locked(): void
    {
        $e = $this->entry($this->maths, '2026-12-08');

        $this->actingAs($this->secretariat)->post(route('admin.cahier.visa', $this->cm2), ['semaine' => '2026-12-07'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.cahier.visa', $this->cm2), ['semaine' => '2026-12-09', 'comment' => 'RAS'])->assertRedirect();

        $visa = LogbookVisa::sole();
        $this->assertSame('2026-12-07', $visa->week_start->toDateString()); // ramené au lundi
        $this->assertTrue($e->fresh()->isLocked());

        // Plus de modification, ni d'ajout dans cette semaine pour cette classe.
        $this->actingAs($this->teacher)->put(route('enseignant.cahier.update', $e), ['held_on' => '2026-12-08', 'title' => 'X'])->assertForbidden();
        $this->actingAs($this->teacher)->delete(route('enseignant.cahier.destroy', $e))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('enseignant.cahier.store'), ['assignment' => $this->francais->id, 'held_on' => '2026-12-09', 'title' => 'Ajout'])->assertSessionHasErrors('held_on');
        // Une autre classe n'est pas concernée.
        $this->actingAs($this->otherTeacher)->post(route('enseignant.cahier.store'), ['assignment' => $this->maths4B->id, 'held_on' => '2026-12-09', 'title' => 'Thalès'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('admin.cahier.show', [$this->cm2, 'semaine' => '2026-12-07']))->assertOk()->assertSee('RAS');
        $this->actingAs($this->secretariat)->delete(route('admin.cahier.visa.destroy', $this->cm2), ['semaine' => '2026-12-07'])->assertForbidden();
        $this->actingAs($this->admin)->delete(route('admin.cahier.visa.destroy', $this->cm2), ['semaine' => '2026-12-07'])->assertRedirect();
        $this->assertFalse($e->fresh()->isLocked());
    }

    public function test_future_weeks_cannot_be_signed(): void
    {
        $this->actingAs($this->admin)->post(route('admin.cahier.visa', $this->cm2), ['semaine' => '2026-12-14'])->assertStatus(422);
        $this->assertSame(0, LogbookVisa::count());
    }

    public function test_director_sees_subjects_without_recent_lessons(): void
    {
        $this->entry($this->maths, '2026-12-09');
        $this->entry($this->francais, '2026-11-30'); // plus de 7 jours
        $this->entry($this->maths4B, '2026-12-08', ['homework_kind' => 'controle', 'homework' => 'Thalès', 'homework_due_on' => '2026-12-15']);

        $this->actingAs($this->admin)->get(route('admin.cahier.index'))
            ->assertOk()
            ->assertSeeInOrder(['CM2 A', '1 en retard', 'Français'])
            ->assertSee('À jour');
        $this->actingAs($this->admin)->get(route('admin.cahier.show', $this->cm2))->assertOk()->assertSee('En retard');
    }

    // --- Parent ----------------------------------------------------------------

    public function test_parent_sees_upcoming_homework_of_their_child_only(): void
    {
        $this->entry($this->maths, '2026-12-10', ['homework_kind' => 'exercices', 'homework' => 'Exercices 4 et 5 page 52', 'homework_due_on' => '2026-12-11']);
        $this->entry($this->francais, '2026-12-01', ['homework_kind' => 'lecon', 'homework' => 'Ancienne leçon', 'homework_due_on' => '2026-12-03']);
        $this->entry($this->maths4B, '2026-12-10', ['homework_kind' => 'controle', 'homework' => 'Contrôle Thalès', 'homework_due_on' => '2026-12-14']);

        $this->actingAs($this->parent)->get(route('parent.devoirs'))
            ->assertOk()
            ->assertSee('Pour demain')
            ->assertSee('Exercices 4 et 5 page 52')
            ->assertDontSee('Ancienne leçon')
            ->assertDontSee('Contrôle Thalès');

        $stranger = Student::factory()->for($this->quatrieme)->create();
        $this->actingAs($this->parent)->get(route('parent.devoirs', $stranger))->assertNotFound();
    }
}
