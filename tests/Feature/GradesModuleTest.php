<?php

namespace Tests\Feature;

use App\Enums\Cycle;
use App\Enums\Role;
use App\Models\Classroom;
use App\Models\ClassroomSubject;
use App\Models\Evaluation;
use App\Models\Grade;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TermValidation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Module notes et bulletins : saisie, calculs, validation, bulletins, et surtout les droits. */
class GradesModuleTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $classroom;

    private Term $term;

    private ClassroomSubject $maths;

    private ClassroomSubject $francais;

    private User $teacher;

    private User $otherTeacher;

    private Student $awa;

    private Student $moussa;

    private Student $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');

        $this->classroom = Classroom::factory()->create(['name' => '4e B', 'level' => '4e', 'cycle' => Cycle::College]);
        $this->term = Term::create(['school_year_id' => $this->classroom->school_year_id, 'number' => 1, 'starts_on' => '2026-10-01', 'ends_on' => '2026-12-19', 'report_cards_on' => '2026-12-18']);

        $this->teacher = User::factory()->role(Role::Enseignant)->create(['name' => 'Mme Touré']);
        $this->otherTeacher = User::factory()->role(Role::Enseignant)->create();
        // L'autre enseignant est affecté à la classe (français) mais pas aux maths.
        $this->teacher->classrooms()->attach($this->classroom, ['subject' => 'Mathématiques']);
        $this->otherTeacher->classrooms()->attach($this->classroom, ['subject' => 'Français']);

        $this->maths = $this->assign('Mathématiques', 4, $this->teacher);
        $this->francais = $this->assign('Français', 2, $this->otherTeacher);

        $this->awa = Student::factory()->for($this->classroom)->create(['first_name' => 'Awa', 'last_name' => 'Ndiaye', 'gender' => 'F']);
        $this->moussa = Student::factory()->for($this->classroom)->create(['first_name' => 'Moussa', 'last_name' => 'Sarr', 'gender' => 'M']);
        $this->outsider = Student::factory()->create(['first_name' => 'Zeynab', 'last_name' => 'Horsclasse']);
    }

    private function assign(string $subject, int $coef, ?User $teacher): ClassroomSubject
    {
        $cs = new ClassroomSubject(['classroom_id' => $this->classroom->id, 'subject_id' => Subject::firstOrCreate(['name' => $subject])->id, 'coefficient' => $coef]);
        $cs->teacher_id = $teacher?->id;
        $cs->save();

        return $cs;
    }

    private function evaluation(ClassroomSubject $cs, string $kind = 'composition'): Evaluation
    {
        $e = new Evaluation(['kind' => $kind, 'title' => null, 'held_on' => '2026-12-08']);
        $e->classroom_id = $cs->classroom_id;
        $e->subject_id = $cs->subject_id;
        $e->term_id = $this->term->id;
        $e->scale = 20;
        $e->save();

        return $e;
    }

    private function grade(Evaluation $e, Student $s, float $score): void
    {
        Grade::create(['evaluation_id' => $e->id, 'student_id' => $s->id, 'score' => $score, 'is_absent' => false]);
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

    private function validate(): void
    {
        $v = new TermValidation(['classroom_id' => $this->classroom->id, 'term_id' => $this->term->id]);
        $v->validated_at = now();
        $v->save();
    }

    // --- Saisie par l'enseignant ------------------------------------------

    public function test_teacher_creates_an_evaluation_and_enters_grades(): void
    {
        $this->actingAs($this->teacher)->get(route('enseignant.notes'))->assertOk()->assertSee('Mathématiques · 4e B')->assertDontSee('Français · 4e B');

        $this->actingAs($this->teacher)->post(route('enseignant.evaluations.store'), [
            'assignment' => $this->maths->id, 'kind' => 'composition', 'held_on' => '2026-12-08',
        ])->assertRedirect();
        $evaluation = Evaluation::sole();
        $this->assertSame(20, $evaluation->scale);
        $this->assertSame($this->term->id, $evaluation->term_id);

        $this->actingAs($this->teacher)->get(route('enseignant.evaluations.show', $evaluation))
            ->assertOk()->assertSee('Note sur 20')->assertSee('Coefficient 4')->assertSee('0 / 2 saisies');

        $this->actingAs($this->teacher)->put(route('enseignant.evaluations.update', $evaluation), [
            'notes' => [$this->awa->id => '14,5', $this->moussa->id => 'abs'],
        ])->assertRedirect(route('enseignant.evaluations.show', $evaluation));

        $this->assertSame(14.5, Grade::where('student_id', $this->awa->id)->value('score') + 0.0);
        $this->assertTrue((bool) Grade::where('student_id', $this->moussa->id)->value('is_absent'));
    }

    public function test_autosave_returns_progress_and_provisional_average(): void
    {
        $e = $this->evaluation($this->maths);

        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->awa->id => '12']])
            ->assertOk()->assertJson(['entered' => 1, 'total' => 2, 'average' => '12', 'scale' => 20]);
        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->moussa->id => '9,5']])
            ->assertOk()->assertJson(['entered' => 2, 'average' => '10,8']);
        // Vider une case supprime la note.
        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->moussa->id => '']])
            ->assertOk()->assertJson(['entered' => 1]);
    }

    public function test_out_of_scale_or_malformed_grade_is_rejected(): void
    {
        $e = $this->evaluation($this->maths);

        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->awa->id => '21', $this->moussa->id => '12']])
            ->assertStatus(422)->assertJsonPath('saved', [$this->moussa->id])->assertJsonStructure(['errors' => ["notes.{$this->awa->id}"]]);
        $this->assertDatabaseMissing('grades', ['student_id' => $this->awa->id]);

        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->awa->id => '12,555']])->assertStatus(422);
        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->awa->id => ['x']]])->assertStatus(422);
    }

    public function test_teacher_cannot_grade_a_student_outside_the_class(): void
    {
        $e = $this->evaluation($this->maths);

        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->outsider->id => '15']])->assertForbidden();
        $this->assertDatabaseMissing('grades', ['student_id' => $this->outsider->id]);
    }

    public function test_teacher_cannot_touch_another_teachers_subject(): void
    {
        $francais = $this->evaluation($this->francais);

        // Même classe, mais pas la même matière.
        $this->actingAs($this->teacher)->get(route('enseignant.evaluations.show', $francais))->assertForbidden();
        $this->actingAs($this->teacher)->put(route('enseignant.evaluations.update', $francais), ['notes' => [$this->awa->id => '2']])->assertForbidden();
        $this->actingAs($this->teacher)->delete(route('enseignant.evaluations.destroy', $francais))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('enseignant.evaluations.store'), [
            'assignment' => $this->francais->id, 'kind' => 'devoir', 'held_on' => '2026-12-08',
        ])->assertForbidden();
        $this->assertSame(0, Grade::count());
        $this->assertSame(1, Evaluation::count());
    }

    public function test_unassigned_subject_cannot_be_graded_by_anyone(): void
    {
        $anglais = $this->assign('Anglais', 2, null);
        $e = $this->evaluation($anglais);

        $this->actingAs($this->teacher)->get(route('enseignant.evaluations.show', $e))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('enseignant.evaluations.store'), ['assignment' => $anglais->id, 'kind' => 'devoir', 'held_on' => '2026-12-08'])->assertForbidden();
    }

    public function test_deactivated_teacher_is_refused(): void
    {
        $e = $this->evaluation($this->maths);
        $this->teacher->is_active = false;
        $this->teacher->save();

        // Session déjà ouverte : le compte est déconnecté à la requête suivante.
        $this->actingAs($this->teacher)->get(route('enseignant.evaluations.show', $e))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_only_teachers_reach_grade_entry(): void
    {
        $e = $this->evaluation($this->maths);
        foreach ([Role::Admin, Role::Secretariat, Role::Parent] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get(route('enseignant.notes'))->assertForbidden();
            $this->actingAs($user)->get(route('enseignant.evaluations.show', $e))->assertForbidden();
            $this->actingAs($user)->put(route('enseignant.evaluations.update', $e), ['notes' => [$this->awa->id => '20']])->assertForbidden();
        }
        $this->assertSame(0, Grade::count());
    }

    public function test_guests_are_redirected(): void
    {
        $e = $this->evaluation($this->maths);
        $this->get(route('enseignant.notes'))->assertRedirect(route('login'));
        $this->get(route('enseignant.evaluations.show', $e))->assertRedirect(route('login'));
        $this->get(route('admin.notes.index'))->assertRedirect(route('login'));
        $this->get(route('report-cards.show', [$this->term, $this->awa]))->assertRedirect(route('login'));
        $this->get(route('parent.notes'))->assertRedirect(route('login'));
    }

    public function test_evaluation_with_grades_cannot_be_deleted(): void
    {
        $e = $this->evaluation($this->maths);
        $this->grade($e, $this->awa, 12);

        $this->actingAs($this->teacher)->delete(route('enseignant.evaluations.destroy', $e))->assertSessionHasErrors('evaluation');
        $this->assertModelExists($e);

        $empty = $this->evaluation($this->maths, 'devoir');
        $this->actingAs($this->teacher)->delete(route('enseignant.evaluations.destroy', $empty))->assertRedirect(route('enseignant.notes'));
        $this->assertModelMissing($empty);
    }

    // --- Validation par la direction ----------------------------------------

    public function test_validated_results_lock_grades(): void
    {
        $e = $this->evaluation($this->maths);
        $this->grade($e, $this->awa, 12);
        $this->validate();

        $this->actingAs($this->teacher)->get(route('enseignant.evaluations.show', $e))->assertOk()->assertSee('ne sont plus modifiables')->assertDontSee('Enregistrer les notes');
        $this->actingAs($this->teacher)->putJson(route('enseignant.evaluations.update', $e), ['notes' => [$this->awa->id => '20']])->assertForbidden();
        $this->actingAs($this->teacher)->post(route('enseignant.evaluations.store'), ['assignment' => $this->maths->id, 'kind' => 'devoir', 'held_on' => '2026-12-09'])
            ->assertSessionHasErrors('assignment');
        $this->assertSame(12.0, Grade::sole()->score);
    }

    public function test_only_direction_validates_and_reopens(): void
    {
        $secretariat = User::factory()->role(Role::Secretariat)->create();
        $admin = User::factory()->role(Role::Admin)->create();

        $this->actingAs($secretariat)->post(route('admin.notes.validate', [$this->classroom, $this->term]))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('admin.notes.validate', [$this->classroom, $this->term]))->assertForbidden();
        $this->assertSame(0, TermValidation::count());

        $this->actingAs($admin)->post(route('admin.notes.validate', [$this->classroom, $this->term]))->assertRedirect();
        $this->assertSame($admin->id, TermValidation::sole()->validated_by);

        $this->actingAs($secretariat)->delete(route('admin.notes.reopen', [$this->classroom, $this->term]))->assertForbidden();
        $this->assertSame(1, TermValidation::count());
        $this->actingAs($admin)->delete(route('admin.notes.reopen', [$this->classroom, $this->term]))->assertRedirect();
        $this->assertSame(0, TermValidation::count());
    }

    public function test_results_pages_are_for_staff_only(): void
    {
        $compo = $this->evaluation($this->maths);
        $this->grade($compo, $this->awa, 16);
        $this->grade($compo, $this->moussa, 11);

        foreach ([Role::Admin, Role::Secretariat] as $role) {
            $user = User::factory()->role($role)->create();
            $this->actingAs($user)->get(route('admin.notes.index'))->assertOk()->assertSee('4e B');
            $this->actingAs($user)->get(route('admin.notes.show', [$this->classroom, $this->term]))
                ->assertOk()->assertSeeInOrder(['1re', 'Ndiaye Awa', '16', '2e', 'Sarr Moussa', '11']);
            $this->actingAs($user)->get(route('admin.notes.report-cards', [$this->classroom, $this->term]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        foreach ([$this->teacher, $this->parentOf($this->awa)] as $user) {
            $this->actingAs($user)->get(route('admin.notes.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notes.show', [$this->classroom, $this->term]))->assertForbidden();
            $this->actingAs($user)->get(route('admin.notes.report-cards', [$this->classroom, $this->term]))->assertForbidden();
        }
    }

    public function test_class_report_cards_pdf_has_one_page_per_student(): void
    {
        $compo = $this->evaluation($this->maths);
        $this->grade($compo, $this->awa, 16);
        $admin = User::factory()->role(Role::Admin)->create();

        $pdf = $this->actingAs($admin)->get(route('admin.notes.report-cards', [$this->classroom, $this->term]))->assertOk()->getContent();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Count 2', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
    }

    // --- Parents ------------------------------------------------------------

    public function test_parent_sees_latest_grades_and_report_card_date(): void
    {
        $compo = $this->evaluation($this->maths);
        $this->grade($compo, $this->awa, 7.5);
        $this->grade($compo, $this->moussa, 3);
        $parent = $this->parentOf($this->awa);

        $this->actingAs($parent)->get('/parent')->assertOk()
            ->assertSee('Dernières notes')->assertSee('Mathématiques · composition')->assertSee('7,5 / 20')
            ->assertSee('Bulletin du 1er trimestre')->assertSee('Disponible le 18 décembre');
        $this->actingAs($parent)->get(route('parent.notes'))->assertOk()->assertSee('7,5 / 20')->assertDontSee('3 / 20');
    }

    public function test_parent_cannot_see_grades_of_another_child(): void
    {
        $compo = $this->evaluation($this->maths);
        $this->grade($compo, $this->moussa, 3);
        $parent = $this->parentOf($this->awa);

        $this->actingAs($parent)->get(route('parent.notes', $this->moussa))->assertForbidden();
    }

    public function test_parent_downloads_own_childs_report_card_only_once_validated(): void
    {
        $compo = $this->evaluation($this->maths);
        $this->grade($compo, $this->awa, 14);
        $this->grade($compo, $this->moussa, 10);
        $parent = $this->parentOf($this->awa);

        $this->actingAs($parent)->get(route('report-cards.show', [$this->term, $this->awa]))->assertForbidden();

        $this->validate();
        $this->actingAs($parent)->get(route('report-cards.show', [$this->term, $this->awa]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($parent)->get(route('report-cards.show', [$this->term, $this->moussa]))->assertForbidden();
        $this->actingAs($parent)->get('/parent')->assertSee('Disponible · télécharger le PDF');
    }

    public function test_teachers_cannot_download_report_cards(): void
    {
        $this->validate();
        $this->actingAs($this->teacher)->get(route('report-cards.show', [$this->term, $this->awa]))->assertForbidden();
    }

    public function test_staff_can_download_any_report_card(): void
    {
        $secretariat = User::factory()->role(Role::Secretariat)->create();
        $this->actingAs($secretariat)->get(route('report-cards.show', [$this->term, $this->awa]))->assertOk();
    }
}
