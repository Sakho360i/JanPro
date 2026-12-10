<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\SchoolYear;
use App\Services\Messaging\AnnouncementSender;
use App\Support\SmsText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Annonces ciblées : rédaction et suivi (direction, secrétariat), lecture (parents visés). */
class AnnouncementController extends Controller
{
    public function __construct(private AnnouncementSender $sender) {}

    public function index(): View
    {
        $this->authorize('viewAny', Announcement::class);

        $announcements = Announcement::query()
            ->with('author')
            ->withCount([
                'recipients',
                'recipients as app_count' => fn ($q) => $q->where('in_app', true),
                'recipients as read_count' => fn ($q) => $q->whereNotNull('read_at'),
                'outboundMessages',
            ])
            ->latest('sent_at')
            ->paginate(20);

        return view('admin.annonces.index', ['announcements' => $announcements]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Announcement::class);
        $year = SchoolYear::current();
        $classrooms = Classroom::query()->where('school_year_id', $year?->id)->withCount('students')->orderBy('id')->get();

        $estimate = $this->sender->estimate('ecole', null);

        return view('admin.annonces.create', [
            'classrooms' => $classrooms,
            'levels' => $classrooms->groupBy('level')->map->sum('students_count'),
            'estimate' => $estimate,
            'smsMax' => config('messages.sms_max_segments'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Announcement::class);
        $year = SchoolYear::current();
        $levels = Classroom::where('school_year_id', $year?->id)->distinct()->pluck('level')->all();
        $classIds = Classroom::where('school_year_id', $year?->id)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $validator = validator($request->all(), [
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:3000'],
            'sms_body' => ['nullable', 'string', 'max:320'],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            'level' => ['nullable', 'required_if:audience,niveau', Rule::in($levels)],
            'classroom' => ['nullable', 'required_if:audience,classe', Rule::in($classIds)],
            'channels' => ['nullable', 'array'],
            'channels.*' => [Rule::in(['sms', 'whatsapp'])],
            'audio' => ['nullable', 'file', 'extensions:'.implode(',', config('messages.audio.extensions')), 'mimetypes:'.implode(',', config('messages.audio.mimetypes')), 'max:'.config('messages.audio.max_kb')],
        ], [
            'level.required_if' => 'Choisissez le niveau.',
            'classroom.required_if' => 'Choisissez la classe.',
            'audio.extensions' => 'Le message vocal doit être un fichier audio (m4a, mp3, ogg, opus, wav…).',
            'audio.mimetypes' => 'Le message vocal doit être un fichier audio (m4a, mp3, ogg, opus, wav…).',
        ], ['title' => 'titre', 'body' => 'message', 'sms_body' => 'version SMS', 'audience' => 'destinataires', 'audio' => 'message vocal']);

        // Si l'annonce part aussi par SMS / WhatsApp, elle doit tenir en peu de SMS.
        $validator->after(function (Validator $v) use ($request) {
            if ($v->errors()->isNotEmpty() || empty($request->input('channels'))) {
                return;
            }
            $short = trim((string) $request->input('sms_body'));
            if ($short === '') {
                $v->errors()->add('sms_body', 'Écrivez une version courte : elle part par SMS / WhatsApp.');

                return;
            }
            $text = SmsText::simplify(config('messages.sms_signature').' : '.$short.($request->hasFile('audio') ? ' (Message vocal dans JàngPro)' : ''));
            if (SmsText::segments($text) > config('messages.sms_max_segments')) {
                $v->errors()->add('sms_body', 'La version SMS est trop longue : '.SmsText::segments($text).' SMS au lieu de '.config('messages.sms_max_segments').' au plus.');
            }
        });
        $data = $validator->validate();

        $announcement = $this->sender->send($request->user(), [
            'title' => $data['title'],
            'body' => $data['body'],
            'sms_body' => isset($data['sms_body']) && trim($data['sms_body']) !== '' ? trim($data['sms_body']) : null,
            'audience' => $data['audience'],
            'audience_value' => match ($data['audience']) {
                'niveau' => $data['level'],
                'classe' => $data['classroom'],
                default => null,
            },
            'channels' => $data['channels'] ?? [],
        ], $request->file('audio'));

        return redirect()->route('annonces.show', $announcement)
            ->with('status', "Annonce envoyée à {$announcement->recipients()->count()} famille(s) (simulation : aucun SMS réel).");
    }

    public function show(Request $request, Announcement $announcement): View
    {
        $this->authorize('view', $announcement);
        $user = $request->user();

        if ($user->role === Role::Parent) {
            $announcement->recipients()->whereHas('guardian', fn ($g) => $g->where('user_id', $user->id))
                ->whereNull('read_at')->update(['read_at' => now()]);
            $user->unreadNotifications()->where('data->announcement_id', $announcement->id)->update(['read_at' => now()]);

            return view('annonces.show', ['announcement' => $announcement]);
        }

        $announcement->load('author')->loadCount([
            'recipients',
            'recipients as app_count' => fn ($q) => $q->where('in_app', true),
            'recipients as read_count' => fn ($q) => $q->whereNotNull('read_at'),
        ]);

        return view('admin.annonces.show', [
            'announcement' => $announcement,
            'outbound' => $announcement->outboundMessages()->with('student')->latest('id')->paginate(30),
            'smsText' => $this->sender->externalText($announcement),
        ]);
    }

    public function audio(Announcement $announcement): StreamedResponse
    {
        $this->authorize('view', $announcement);
        abort_unless($announcement->audio_path, 404);

        return Storage::disk(config('messages.audio.disk'))->response($announcement->audio_path, 'annonce-vocale.'.pathinfo($announcement->audio_path, PATHINFO_EXTENSION));
    }
}
