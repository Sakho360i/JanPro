<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\Conversation;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Student;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Notifications\NewConversationMessage;
use App\Services\Messaging\ConversationService;
use App\Support\SmsText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Module « Messages / Communication parents » : accès d'abord, puis envois. */
class MessagesModuleTest extends TestCase
{
    use RefreshDatabase;

    private Classroom $cm2;

    private Classroom $other;

    private User $admin;

    private User $secretariat;

    private User $teacher;

    private User $otherTeacher;

    private User $parent;

    private User $otherParent;

    private Guardian $guardian;

    private Guardian $noAccount;

    private Student $awa;

    private Student $ibou;

    private Student $pape;

    private Student $moussa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->cm2 = Classroom::factory()->create(['name' => 'CM2 A', 'level' => 'CM2']);
        $this->other = Classroom::factory()->create(['name' => '4e B', 'level' => '4e']);

        $this->admin = User::factory()->role(Role::Admin)->create(['name' => 'M. Diallo']);
        $this->secretariat = User::factory()->role(Role::Secretariat)->create();
        $this->teacher = User::factory()->role(Role::Enseignant)->create(['name' => 'M. Sène']);
        $this->teacher->classrooms()->attach($this->cm2);
        $this->otherTeacher = User::factory()->role(Role::Enseignant)->create(['name' => 'Mme Touré']);
        $this->otherTeacher->classrooms()->attach($this->other);

        $this->awa = Student::factory()->for($this->cm2)->create(['first_name' => 'Awa', 'last_name' => 'Ndiaye']);
        $this->ibou = Student::factory()->for($this->other)->create(['first_name' => 'Ibou', 'last_name' => 'Ndiaye']);
        $this->pape = Student::factory()->for($this->cm2)->create(['first_name' => 'Pape', 'last_name' => 'Kane']);
        $this->moussa = Student::factory()->for($this->other)->create(['first_name' => 'Moussa', 'last_name' => 'Sarr']);

        [$this->parent, $this->guardian] = $this->parentOf('77 412 08 33', $this->awa, $this->ibou);
        [$this->otherParent] = $this->parentOf('76 220 51 19', $this->moussa);

        $this->noAccount = Guardian::factory()->create(['first_name' => 'Fatou', 'last_name' => 'Kane', 'phone' => '78 111 22 33']);
        $this->noAccount->students()->attach($this->pape, ['is_primary' => true]);
    }

    /** @return array{0: User, 1: Guardian} */
    private function parentOf(string $phone, Student ...$children): array
    {
        $user = User::factory()->role(Role::Parent)->create();
        $guardian = Guardian::factory()->make(['phone' => $phone]);
        $guardian->user_id = $user->id;
        $guardian->save();
        foreach ($children as $child) {
            $guardian->students()->attach($child, ['is_primary' => true]);
        }

        return [$user, $guardian];
    }

    private function conversation(Student $student, Guardian $guardian, ?User $teacher, User $author, string $body = 'Bonjour'): Conversation
    {
        return app(ConversationService::class)->start($author, $student, $guardian, $teacher, 'Sujet', $body, null);
    }

    // ---------- Accès ----------

    public function test_guests_are_redirected_to_login(): void
    {
        $c = $this->conversation($this->awa, $this->guardian, null, $this->admin);
        foreach ([route('messages.index'), route('messages.create'), route('messages.show', $c), route('notifications.index'), route('admin.annonces.index'), route('admin.envois')] as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
        $this->post(route('messages.store'))->assertRedirect(route('login'));
        $this->post(route('messages.reply', $c))->assertRedirect(route('login'));
    }

    public function test_a_parent_only_sees_conversations_about_their_own_children(): void
    {
        $mine = $this->conversation($this->awa, $this->guardian, $this->teacher, $this->teacher, 'Devoirs de Awa');
        $theirs = $this->conversation($this->moussa, Guardian::where('user_id', $this->otherParent->id)->first(), null, $this->admin, 'Message pour Moussa');

        $this->actingAs($this->parent)->get(route('messages.index'))->assertOk()->assertSee('Devoirs de Awa', false)->assertDontSee('Moussa');
        $this->actingAs($this->parent)->get(route('messages.show', $mine))->assertOk()->assertSee('Devoirs de Awa', false);
        $this->actingAs($this->parent)->get(route('messages.show', $theirs))->assertForbidden();
        $this->actingAs($this->parent)->post(route('messages.reply', $theirs), ['body' => 'Intrus'])->assertForbidden();
        $this->assertDatabaseMissing('conversation_messages', ['body' => 'Intrus']);
    }

    public function test_a_parent_loses_access_when_the_child_is_no_longer_linked(): void
    {
        $c = $this->conversation($this->awa, $this->guardian, null, $this->admin);
        $this->guardian->students()->detach($this->awa);

        $this->actingAs($this->parent)->get(route('messages.show', $c))->assertForbidden();
    }

    public function test_a_parent_cannot_write_about_another_child_or_to_a_teacher_of_another_class(): void
    {
        $this->actingAs($this->parent)->post(route('messages.store'), [
            'student' => $this->moussa->id, 'to' => 'direction', 'subject' => 'Test', 'body' => 'Bonjour',
        ])->assertForbidden();

        // Mme Touré enseigne en 4e B (Ibou), pas en CM2 A (Awa).
        $this->actingAs($this->parent)->post(route('messages.store'), [
            'student' => $this->awa->id, 'to' => (string) $this->otherTeacher->id, 'subject' => 'Test', 'body' => 'Bonjour',
        ])->assertSessionHasErrors('to');

        // Un parent ne peut pas déclencher de SMS.
        $this->actingAs($this->parent)->post(route('messages.store'), [
            'student' => $this->awa->id, 'to' => 'direction', 'subject' => 'Test', 'body' => 'Bonjour', 'also' => 'sms',
        ])->assertSessionHasErrors('also');

        $this->assertSame(0, Conversation::count());
    }

    public function test_a_parent_can_write_to_the_direction_or_to_the_class_teacher(): void
    {
        $this->actingAs($this->parent)->get(route('messages.create', ['eleve' => $this->awa->id]))
            ->assertOk()->assertSee('M. Sène')->assertDontSee('Mme Touré');

        $this->actingAs($this->parent)->post(route('messages.store'), [
            'student' => $this->awa->id, 'to' => (string) $this->teacher->id, 'subject' => 'Absence demain', 'body' => 'Awa sera absente demain.',
        ])->assertRedirect();

        $c = Conversation::sole();
        $this->assertSame($this->teacher->id, $c->teacher_id);
        $this->assertSame($this->guardian->id, $c->guardian_id);
        $this->assertCount(1, $this->teacher->fresh()->unreadNotifications);
        $this->assertCount(0, $this->admin->fresh()->unreadNotifications); // fil d'un enseignant
        $this->assertSame(0, OutboundMessage::count());

        $this->actingAs($this->parent)->post(route('messages.store'), [
            'student' => $this->ibou->id, 'to' => 'direction', 'subject' => 'Transport', 'body' => 'Bonjour',
        ])->assertRedirect();
        $this->assertCount(1, $this->admin->fresh()->unreadNotifications);
        $this->assertCount(1, $this->secretariat->fresh()->unreadNotifications);
        $this->assertCount(1, $this->teacher->fresh()->unreadNotifications); // pas prévenu du fil de la direction
    }

    public function test_a_teacher_only_reaches_parents_of_their_own_students(): void
    {
        $mine = $this->conversation($this->awa, $this->guardian, $this->teacher, $this->teacher);
        $colleague = $this->conversation($this->ibou, $this->guardian, $this->otherTeacher, $this->otherTeacher);
        $direction = $this->conversation($this->awa, $this->guardian, null, $this->admin);

        $this->actingAs($this->teacher)->get(route('messages.show', $mine))->assertOk();
        $this->actingAs($this->teacher)->get(route('messages.show', $colleague))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('messages.show', $direction))->assertForbidden();

        $this->actingAs($this->teacher)->post(route('messages.store'), [
            'student' => $this->moussa->id, 'guardian' => $this->guardian->id, 'subject' => 'X', 'body' => 'Y',
        ])->assertForbidden();
        // Tuteur d'un autre élève, même pour un élève de sa classe.
        $this->actingAs($this->teacher)->post(route('messages.store'), [
            'student' => $this->pape->id, 'guardian' => $this->guardian->id, 'subject' => 'X', 'body' => 'Y',
        ])->assertSessionHasErrors('guardian');

        // L'enseignant ne voit pas les téléphones des tuteurs.
        $this->actingAs($this->teacher)->get(route('messages.create', ['eleve' => $this->awa->id]))->assertOk()->assertDontSee('77 412 08 33');
        $this->actingAs($this->teacher)->get(route('messages.show', $mine))->assertDontSee('77 412 08 33');
        $this->actingAs($this->admin)->get(route('messages.show', $direction))->assertSee('77 412 08 33');
    }

    public function test_a_teacher_loses_access_when_the_student_leaves_their_class(): void
    {
        $c = $this->conversation($this->awa, $this->guardian, $this->teacher, $this->teacher);
        $this->awa->update(['classroom_id' => $this->other->id]);

        $this->actingAs($this->teacher)->get(route('messages.show', $c))->assertForbidden();
    }

    public function test_secretariat_sees_direction_threads_and_admin_reads_teacher_threads_without_replying(): void
    {
        $teacherThread = $this->conversation($this->awa, $this->guardian, $this->teacher, $this->teacher, 'Fil enseignant');
        $direction = $this->conversation($this->awa, $this->guardian, null, $this->admin, 'Fil direction');

        $this->actingAs($this->secretariat)->get(route('messages.index'))->assertSee('Sujet')->assertOk();
        $this->actingAs($this->secretariat)->get(route('messages.show', $direction))->assertOk();
        $this->actingAs($this->secretariat)->get(route('messages.show', $teacherThread))->assertForbidden();

        $this->actingAs($this->admin)->get(route('messages.show', $teacherThread))->assertOk()->assertSee('lecture seule');
        $this->actingAs($this->admin)->post(route('messages.reply', $teacherThread), ['body' => 'Direction'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('messages.reply', $direction), ['body' => 'Réponse'])->assertRedirect();
    }

    public function test_announcements_are_reserved_to_staff_and_visible_only_to_targeted_families(): void
    {
        foreach ([$this->teacher, $this->parent] as $user) {
            $this->actingAs($user)->get(route('admin.annonces.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.annonces.create'))->assertForbidden();
            $this->actingAs($user)->post(route('admin.annonces.store'), ['title' => 'x', 'body' => 'y', 'audience' => 'ecole'])->assertForbidden();
            $this->actingAs($user)->get(route('admin.envois'))->assertForbidden();
        }

        $this->actingAs($this->secretariat)->post(route('admin.annonces.store'), [
            'title' => 'Sortie CM2', 'body' => 'Sortie jeudi.', 'audience' => 'classe', 'classroom' => (string) $this->cm2->id,
        ])->assertRedirect();
        $a = Announcement::sole();

        $this->actingAs($this->parent)->get(route('annonces.show', $a))->assertOk()->assertSee('Sortie jeudi.');
        $this->actingAs($this->otherParent)->get(route('annonces.show', $a))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('annonces.show', $a))->assertForbidden();
        $this->actingAs($this->otherParent)->get(route('messages.index'))->assertDontSee('Sortie CM2');
    }

    // ---------- Annonces ----------

    public function test_a_school_announcement_reaches_each_family_once_by_app_and_sms(): void
    {
        $this->actingAs($this->admin)->post(route('admin.annonces.store'), [
            'title' => 'Réunion samedi', 'body' => 'Réunion des parents samedi à 9 h.',
            'sms_body' => 'Réunion des parents samedi à 9h. Merci de venir.',
            'audience' => 'ecole', 'channels' => ['sms'],
        ])->assertRedirect();

        $a = Announcement::sole();
        $this->assertSame(['app', 'sms'], $a->channels);
        $this->assertSame(4, $a->students_count);
        $this->assertSame(3, $a->recipients()->count()); // Mme Ndiaye (2 enfants), parent de Moussa, Fatou Kane
        // Un SMS par famille : Mme Ndiaye ne reçoit qu'un SMS pour Awa et Ibou.
        $sms = OutboundMessage::where('purpose', 'annonce')->get();
        $this->assertCount(3, $sms);
        $this->assertSame(1, $sms->where('recipient', '77 412 08 33')->count());
        $this->assertStringStartsWith('Les Baobabs : Réunion des parents', $sms->first()->body);
        $this->assertSame($a->id, $sms->first()->announcement_id);
        $this->assertSame($this->admin->id, $sms->first()->sent_by);
        // Cloche : les deux comptes parents.
        $this->assertCount(1, $this->parent->fresh()->unreadNotifications->where('type', NewAnnouncement::class));
        $this->assertCount(1, $this->otherParent->fresh()->unreadNotifications);
    }

    public function test_a_level_announcement_only_targets_that_level(): void
    {
        $this->actingAs($this->admin)->post(route('admin.annonces.store'), [
            'title' => 'Compositions 4e', 'body' => 'Calendrier des compositions.', 'audience' => 'niveau', 'level' => '4e', 'channels' => ['whatsapp'], 'sms_body' => 'Compositions de 4e lundi.',
        ])->assertRedirect();

        $a = Announcement::sole();
        $this->assertSame('Niveau 4e', $a->audience_label);
        $this->assertEqualsCanonicalizing(['76 220 51 19', '77 412 08 33'], OutboundMessage::pluck('recipient')->all());
        $this->assertSame('whatsapp', OutboundMessage::first()->channel->value);
    }

    public function test_sms_announcements_need_a_short_version(): void
    {
        $this->actingAs($this->admin)->post(route('admin.annonces.store'), [
            'title' => 'T', 'body' => 'B', 'audience' => 'ecole', 'channels' => ['sms'],
        ])->assertSessionHasErrors('sms_body');

        $this->actingAs($this->admin)->post(route('admin.annonces.store'), [
            'title' => 'T', 'body' => 'B', 'audience' => 'ecole', 'channels' => ['sms'], 'sms_body' => str_repeat('Très long message. ', 17),
        ])->assertSessionHasErrors('sms_body');

        $this->actingAs($this->admin)->post(route('admin.annonces.store'), [
            'title' => 'T', 'body' => 'B', 'audience' => 'classe',
        ])->assertSessionHasErrors('classroom');

        $this->assertSame(0, Announcement::count());
    }

    public function test_a_parent_reading_an_announcement_marks_it_read(): void
    {
        $this->actingAs($this->admin)->post(route('admin.annonces.store'), ['title' => 'Info', 'body' => 'Texte', 'audience' => 'ecole']);
        $a = Announcement::sole();

        $this->actingAs($this->parent)->get(route('annonces.show', $a))->assertOk();
        $this->assertSame(0, $this->parent->fresh()->unreadNotifications()->count());
        $this->assertNotNull($a->recipients()->where('guardian_id', $this->guardian->id)->value('read_at'));
        $this->actingAs($this->admin)->get(route('annonces.show', $a))->assertOk()->assertSee('1 / 2');
    }

    // ---------- Messages ----------

    public function test_staff_message_notifies_the_parent_and_sms_is_only_an_alert(): void
    {
        $this->actingAs($this->teacher)->post(route('messages.store'), [
            'student' => $this->awa->id, 'guardian' => $this->guardian->id, 'subject' => 'Devoirs',
            'body' => 'Contenu confidentiel sur Awa.', 'also' => 'sms',
        ])->assertRedirect();

        $this->assertCount(1, $this->parent->fresh()->unreadNotifications->where('type', NewConversationMessage::class));
        $sms = OutboundMessage::sole();
        $this->assertSame('message', $sms->purpose);
        $this->assertSame('77 412 08 33', $sms->recipient);
        $this->assertStringNotContainsString('confidentiel', $sms->body);
        $this->assertStringContainsString('Ouvrez JàngPro', $sms->body);

        // Le parent lit : notification lue, message « Lu » pour l'enseignant.
        $c = Conversation::sole();
        $this->actingAs($this->parent)->get(route('messages.show', $c))->assertOk()->assertSee('Contenu confidentiel');
        $this->assertSame(0, $this->parent->fresh()->unreadNotifications()->count());
        $this->assertNotNull($c->messages()->first()->read_at);
    }

    public function test_a_parent_without_the_app_gets_the_text_by_sms_and_it_must_be_short(): void
    {
        $this->actingAs($this->teacher)->post(route('messages.store'), [
            'student' => $this->pape->id, 'guardian' => $this->noAccount->id, 'subject' => 'Long', 'body' => str_repeat('Message trop long pour un SMS. ', 12),
        ])->assertSessionHasErrors('body');

        $this->actingAs($this->teacher)->post(route('messages.store'), [
            'student' => $this->pape->id, 'guardian' => $this->noAccount->id, 'subject' => 'Rdv', 'body' => 'Merci de passer me voir lundi à 12h.',
        ])->assertRedirect();

        $sms = OutboundMessage::sole();
        $this->assertSame('sms', $sms->channel->value);
        $this->assertSame('Les Baobabs (Pape) : Merci de passer me voir lundi à 12h.', $sms->body);
        $this->assertSame('sms', Conversation::sole()->messages()->first()->channels);
    }

    public function test_voice_messages_are_stored_privately_and_served_only_to_participants(): void
    {
        $this->actingAs($this->parent)->post(route('messages.store'), [
            'student' => $this->awa->id, 'to' => 'direction', 'subject' => 'Vocal',
            'audio' => UploadedFile::fake()->create('note.m4a', 300, 'audio/mp4'),
        ])->assertRedirect();

        $c = Conversation::sole();
        $m = $c->messages()->first();
        $this->assertNull($m->body);
        Storage::disk('local')->assertExists($m->audio_path);

        $this->actingAs($this->parent)->get(route('messages.audio', [$c, $m]))->assertOk();
        $this->actingAs($this->secretariat)->get(route('messages.audio', [$c, $m]))->assertOk();
        $this->actingAs($this->otherParent)->get(route('messages.audio', [$c, $m]))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('messages.audio', [$c, $m]))->assertForbidden();

        $this->actingAs($this->parent)->post(route('messages.reply', $c), [
            'audio' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('audio');
        $this->actingAs($this->parent)->post(route('messages.reply', $c), [])->assertSessionHasErrors('body');
    }

    public function test_the_send_history_lists_every_purpose_with_filters(): void
    {
        OutboundMessage::create(['channel' => 'sms', 'recipient' => '77 000 00 01', 'body' => 'Relance', 'purpose' => 'relance', 'student_id' => $this->awa->id, 'status' => 'simule']);
        OutboundMessage::create(['channel' => 'whatsapp', 'recipient' => '77 000 00 02', 'body' => 'Absence de Pape', 'purpose' => 'absence', 'student_id' => $this->pape->id, 'status' => 'simule']);

        $this->actingAs($this->secretariat)->get(route('admin.envois'))->assertOk()->assertSee('Relance')->assertSee('Absence de Pape');
        $this->actingAs($this->secretariat)->get(route('admin.envois', ['motif' => 'absence']))->assertOk()->assertDontSee('77 000 00 01')->assertSee('Absence de Pape');
        $this->actingAs($this->secretariat)->get(route('admin.envois', ['canal' => 'sms']))->assertOk()->assertSee('77 000 00 01')->assertDontSee('Absence de Pape');
        $this->actingAs($this->secretariat)->get(route('admin.envois', ['q' => 'Pape']))->assertOk()->assertSee('Absence de Pape')->assertDontSee('77 000 00 01');
    }

    public function test_notifications_belong_to_their_owner_and_only_redirect_internally(): void
    {
        $this->conversation($this->awa, $this->guardian, null, $this->admin);
        $n = $this->parent->notifications()->first();

        $this->actingAs($this->otherParent)->get(route('notifications.open', $n->id))->assertNotFound();
        $this->actingAs($this->parent)->get(route('notifications.open', $n->id))->assertRedirect(route('messages.show', Conversation::sole(), false));
        $this->assertNotNull($n->fresh()->read_at);

        $n->forceFill(['data' => ['url' => 'https://exemple.com', 'title' => 'x']])->save();
        $this->actingAs($this->parent)->get(route('notifications.open', $n->id))->assertRedirect(route('notifications.index'));
    }

    public function test_dashboard_button_opens_the_announcement_form_and_parent_sees_the_bell(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.annonces.create'), false);
        $this->actingAs($this->admin)->get(route('admin.annonces.create'))->assertOk()->assertSee('CM2 A');

        $this->conversation($this->awa, $this->guardian, null, $this->admin);
        $this->actingAs($this->parent)->get(route('parent.accueil'))->assertOk()->assertSee('1 non lues');
    }

    public function test_sms_length_counts_gsm_and_unicode(): void
    {
        $this->assertSame(1, SmsText::segments(str_repeat('é', 160)));
        $this->assertSame(2, SmsText::segments(str_repeat('a', 161)));
        $this->assertSame(1, SmsText::segments(str_repeat('a', 69).'ç'));
        $this->assertSame(2, SmsText::segments(str_repeat('a', 70).'ç'));
        $this->assertSame('Lecon de francais', SmsText::simplify('Leçon de français'));
        $this->assertTrue(SmsText::isGsm(SmsText::simplify('Fête, côté, être « ok » — merci…')));
    }
}
