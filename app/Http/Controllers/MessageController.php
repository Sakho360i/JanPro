<?php

namespace App\Http\Controllers;

use App\Enums\MessageChannel;
use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use App\Services\Messaging\ConversationService;
use App\Support\SmsText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Messagerie école ↔ parents, commune à tous les rôles. Les droits viennent de
 * Conversation::scopeVisibleTo(), de ConversationPolicy et de Student::visibleTo().
 */
class MessageController extends Controller
{
    public function __construct(private ConversationService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $conversations = Conversation::query()
            ->visibleTo($user)
            ->withUnreadFor($user)
            ->with(['student.classroom', 'guardian', 'teacher', 'latestMessage'])
            ->orderByDesc('last_message_at')
            ->paginate(30);

        $announcements = $user->role === Role::Parent
            ? Announcement::query()
                ->whereHas('recipients.guardian', fn ($g) => $g->where('user_id', $user->id))
                ->latest('sent_at')->limit(10)->get()
            : collect();

        return view('messages.index', [
            'layout' => $this->layout($user),
            'conversations' => $conversations,
            'announcements' => $announcements,
        ]);
    }

    public function create(Request $request): View
    {
        $user = $request->user();
        $student = $request->filled('eleve')
            ? Student::query()->visibleTo($user)->with('classroom.teachers', 'guardians')->find((int) $request->query('eleve'))
            : null;

        $matches = collect();
        if (! $student) {
            $q = trim((string) $request->query('q', ''));
            $matches = Student::query()->visibleTo($user)->with('classroom')
                ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                    ->where('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhere('matricule', 'like', "%{$q}%")))
                ->when($q === '' && $user->role !== Role::Parent && $user->role !== Role::Enseignant, fn ($query) => $query->whereRaw('1 = 0'))
                ->orderBy('last_name')->orderBy('first_name')->limit(20)->get();
        }

        return view('messages.create', [
            'layout' => $this->layout($user),
            'student' => $student,
            'matches' => $matches,
            'guardians' => $student ? $this->guardiansFor($user, $student) : collect(),
            'teachers' => $student && $user->role === Role::Parent ? $student->classroom?->teachers->where('is_active', true) ?? collect() : collect(),
            'canSeePhones' => $user->isStaff(),
            'smsMax' => config('messages.sms_max_segments'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $student = Student::query()->visibleTo($user)->with('classroom.teachers')->find((int) $request->input('student'));
        abort_unless($student, 403);

        $guardianIds = $this->guardiansFor($user, $student)->pluck('id')->all();
        $teacherIds = $user->role === Role::Parent ? ($student->classroom?->teachers->where('is_active', true)->pluck('id')->all() ?? []) : [];

        $data = $this->validateMessage($request, [
            'guardian' => [Rule::requiredIf($user->role !== Role::Parent), 'nullable', Rule::in($guardianIds)],
            'to' => [Rule::requiredIf($user->role === Role::Parent), 'nullable', Rule::in(['direction', ...array_map('strval', $teacherIds)])],
            'subject' => ['required', 'string', 'max:120'],
        ], fn () => $user->role === Role::Parent ? null : Guardian::find($request->input('guardian')));

        $guardian = $user->role === Role::Parent ? $user->guardian : Guardian::findOrFail($data['guardian']);
        abort_unless($guardian && in_array($guardian->id, $guardianIds, true), 403);

        $teacher = match ($user->role) {
            Role::Enseignant => $user,
            Role::Parent => ($data['to'] ?? 'direction') === 'direction' ? null : User::find((int) $data['to']),
            default => null,
        };

        $conversation = $this->service->start(
            $user, $student, $guardian, $teacher, $data['subject'], $data['body'] ?? null,
            $request->file('audio'), $this->alsoBy($user, $data),
        );

        return redirect()->route('messages.show', $conversation)->with('status', 'Message envoyé.');
    }

    public function show(Request $request, Conversation $conversation): View
    {
        $this->authorize('view', $conversation);
        $user = $request->user();
        $conversation->load(['student.classroom', 'guardian', 'teacher', 'messages.sender']);
        $this->service->markRead($conversation, $user);

        return view('messages.show', [
            'layout' => $this->layout($user),
            'conversation' => $conversation,
            'canReply' => $user->can('reply', $conversation),
            'canSeePhones' => $user->isStaff(),
            'isParent' => $user->role === Role::Parent,
            'smsMax' => config('messages.sms_max_segments'),
        ]);
    }

    public function reply(Request $request, Conversation $conversation): RedirectResponse
    {
        $this->authorize('reply', $conversation);
        $conversation->load('guardian', 'student', 'teacher');
        $data = $this->validateMessage($request, [], fn () => $conversation->guardian);

        $this->service->post($conversation, $request->user(), $data['body'] ?? null, $request->file('audio'), $this->alsoBy($request->user(), $data));

        return redirect()->route('messages.show', $conversation)->with('status', 'Message envoyé.');
    }

    /** Lecture d'un message vocal, après contrôle d'accès au fil. */
    public function audio(Conversation $conversation, ConversationMessage $message): StreamedResponse
    {
        $this->authorize('view', $conversation);
        abort_unless($message->conversation_id === $conversation->id && $message->audio_path, 404);

        return Storage::disk(config('messages.audio.disk'))->response($message->audio_path, 'message-vocal.'.pathinfo($message->audio_path, PATHINFO_EXTENSION));
    }

    /**
     * Texte et/ou vocal, canal externe facultatif (école seulement), longueur SMS.
     *
     * @param  callable(): ?Guardian  $guardian  tuteur destinataire (pour savoir s'il a un compte)
     */
    private function validateMessage(Request $request, array $extra, callable $guardian): array
    {
        $isParent = $request->user()->role === Role::Parent;
        $validator = validator($request->all(), [
            ...$extra,
            'body' => ['nullable', 'string', 'max:2000', 'required_without:audio'],
            'audio' => ['nullable', 'file', 'extensions:'.implode(',', config('messages.audio.extensions')), 'mimetypes:'.implode(',', config('messages.audio.mimetypes')), 'max:'.config('messages.audio.max_kb')],
            'also' => $isParent ? ['prohibited'] : ['nullable', Rule::in([MessageChannel::Sms->value, MessageChannel::WhatsApp->value])],
        ], [
            'body.required_without' => 'Écrivez un message ou joignez un message vocal.',
            'audio.extensions' => 'Le message vocal doit être un fichier audio (m4a, mp3, ogg, opus, wav…).',
            'audio.mimetypes' => 'Le message vocal doit être un fichier audio (m4a, mp3, ogg, opus, wav…).',
            'audio.max' => 'Le message vocal est trop long (4 Mo au plus, environ 4 minutes).',
        ], ['body' => 'message', 'subject' => 'objet', 'guardian' => 'parent', 'to' => 'destinataire', 'audio' => 'message vocal']);

        // Tuteur sans compte : le texte part tel quel par SMS, il doit rester court.
        $validator->after(function (Validator $v) use ($request, $guardian, $isParent) {
            if ($isParent || $v->errors()->isNotEmpty()) {
                return;
            }
            $g = $guardian();
            if ($g && $g->user_id === null) {
                $body = trim((string) $request->input('body'));
                if ($body === '') {
                    $v->errors()->add('body', "Ce parent n'a pas l'application : écrivez un texte, il partira par SMS.");
                } elseif (SmsText::segments(SmsText::simplify($body)) > config('messages.sms_max_segments')) {
                    $v->errors()->add('body', 'Ce parent n\'a pas l\'application : le message part par SMS et doit tenir en '.config('messages.sms_max_segments').' SMS (environ 300 caractères).');
                }
            }
        });

        return $validator->validate();
    }

    private function alsoBy(User $user, array $data): ?MessageChannel
    {
        return $user->role === Role::Parent || empty($data['also']) ? null : MessageChannel::from($data['also']);
    }

    /** Tuteurs que l'utilisateur peut joindre pour cet élève. */
    private function guardiansFor(User $user, Student $student)
    {
        $guardians = $student->guardians()->with('user')->get();

        return $user->role === Role::Parent
            ? $guardians->where('user_id', $user->id)->values()
            : $guardians;
    }

    private function layout(User $user): string
    {
        return $user->role === Role::Parent ? 'layouts.mobile' : 'layouts.staff';
    }
}
