<?php

namespace App\Services\Messaging;

use App\Contracts\MessageGateway;
use App\Enums\MessageChannel;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\Guardian;
use App\Models\SchoolYear;
use App\Models\Student;
use App\Models\User;
use App\Notifications\NewAnnouncement;
use App\Support\SmsText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Annonces ciblées (toute l'école, un niveau, une classe).
 * Un envoi par famille : le tuteur principal de chaque élève, dédoublonné
 * (une mère de trois enfants reçoit un seul SMS). Les autres tuteurs ayant un
 * compte parent voient aussi l'annonce dans l'application.
 * Envoi synchrone dans ce prototype (simulation) ; en production, passer par une file.
 */
class AnnouncementSender
{
    public function __construct(private MessageGateway $gateway) {}

    /** Élèves visés : année en cours seulement. */
    public function students(string $audience, ?string $value): Builder
    {
        $year = SchoolYear::current();
        $query = Student::query()->whereHas('classroom', fn (Builder $c) => $c->where('school_year_id', $year?->id));

        return match ($audience) {
            'ecole' => $query,
            'niveau' => $query->whereHas('classroom', fn (Builder $c) => $c->where('level', $value)),
            'classe' => $query->where('classroom_id', (int) $value),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public function audienceLabel(string $audience, ?string $value): string
    {
        return match ($audience) {
            'ecole' => "Toute l'école",
            'niveau' => "Niveau {$value}",
            'classe' => 'Classe '.(Classroom::find((int) $value)?->name ?? '?'),
            default => '?',
        };
    }

    /**
     * @param  array{title: string, body: string, sms_body: ?string, audience: string, audience_value: ?string, channels: list<string>}  $data
     */
    public function send(User $author, array $data, ?UploadedFile $audio = null): Announcement
    {
        $students = $this->students($data['audience'], $data['audience_value'])
            ->with(['guardians' => fn ($q) => $q->with('user')])
            ->get();

        return DB::transaction(function () use ($author, $data, $audio, $students) {
            $announcement = new Announcement([
                ...$data,
                'audience_label' => $this->audienceLabel($data['audience'], $data['audience_value']),
                'channels' => array_values(array_unique(['app', ...$data['channels']])),
            ]);
            $announcement->author_id = $author->id;
            $announcement->students_count = $students->count();
            $announcement->sent_at = now();
            if ($audio) {
                $announcement->audio_path = AudioStore::put($audio, 'annonces/vocal');
            }
            $announcement->save();

            $guardians = $this->guardians($students);
            $announcement->recipients()->createMany($guardians->map(fn (Guardian $g) => [
                'guardian_id' => $g->id,
                'in_app' => $g->user_id !== null,
            ])->values()->all());

            $accounts = $guardians->map->user->filter(fn (?User $u) => $u && $u->is_active)->unique('id');
            Notification::send($accounts, new NewAnnouncement($announcement));

            $external = array_intersect($announcement->channels, ['sms', 'whatsapp']);
            if ($external !== []) {
                $text = $this->externalText($announcement);
                foreach ($this->primaryContacts($students) as $phone => $student) {
                    foreach ($external as $channel) {
                        $out = $this->gateway->send(MessageChannel::from($channel), $phone, $text, 'annonce', $student);
                        $out->announcement_id = $announcement->id;
                        $out->sent_by = $author->id;
                        $out->save();
                    }
                }
            }

            return $announcement;
        });
    }

    /** Version courte (SMS / WhatsApp), signée, avec mention du message vocal. */
    public function externalText(Announcement $announcement): string
    {
        $text = $announcement->sms_body ?: $announcement->title.'. '.$announcement->body;
        $text = config('messages.sms_signature').' : '.$text;
        if ($announcement->audio_path) {
            $text .= ' (Message vocal dans JàngPro)';
        }

        return SmsText::simplify($text);
    }

    /** Tous les tuteurs des élèves visés, sans doublon. */
    private function guardians(Collection $students): Collection
    {
        return $students->flatMap->guardians->unique('id')->values();
    }

    /**
     * Un numéro par famille : téléphone du tuteur principal de chaque élève, dédoublonné.
     *
     * @return array<string, Student> téléphone => premier enfant concerné
     */
    private function primaryContacts(Collection $students): array
    {
        $contacts = [];
        foreach ($students as $student) {
            $phone = $student->primaryGuardian()?->phone;
            if ($phone && ! isset($contacts[$phone])) {
                $contacts[$phone] = $student;
            }
        }

        return $contacts;
    }

    /** Nombre de familles et de comptes parents visés, pour l'aperçu avant envoi. */
    public function estimate(string $audience, ?string $value): array
    {
        $students = $this->students($audience, $value)->with('guardians')->get();

        return [
            'students' => $students->count(),
            'families' => count($this->primaryContacts($students)),
            'accounts' => $this->guardians($students)->whereNotNull('user_id')->count(),
        ];
    }
}
