<?php

namespace App\Services\Messaging;

use App\Contracts\MessageGateway;
use App\Enums\MessageChannel;
use App\Enums\Role;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Guardian;
use App\Models\OutboundMessage;
use App\Models\Student;
use App\Models\User;
use App\Notifications\NewConversationMessage;
use App\Support\SmsText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Écriture dans les fils école ↔ parents, puis prévenance de l'autre partie :
 * cloche de l'application, et pour l'école un SMS / WhatsApp facultatif au tuteur.
 * Un tuteur sans compte parent ne peut être joint que par SMS / WhatsApp.
 */
class ConversationService
{
    public function __construct(private MessageGateway $gateway) {}

    public function start(User $author, Student $student, Guardian $guardian, ?User $teacher, string $subject, ?string $body, ?UploadedFile $audio, ?MessageChannel $alsoBy = null): Conversation
    {
        return DB::transaction(function () use ($author, $student, $guardian, $teacher, $subject, $body, $audio, $alsoBy) {
            $conversation = new Conversation(['subject' => $subject]);
            $conversation->student_id = $student->id;
            $conversation->guardian_id = $guardian->id;
            $conversation->teacher_id = $teacher?->id;
            $conversation->started_by = $author->id;
            $conversation->save();

            $this->post($conversation, $author, $body, $audio, $alsoBy);

            return $conversation;
        });
    }

    public function post(Conversation $conversation, User $author, ?string $body, ?UploadedFile $audio, ?MessageChannel $alsoBy = null): ConversationMessage
    {
        $conversation->loadMissing('guardian', 'student', 'teacher');
        $fromParent = $author->role === Role::Parent;
        $body = $body !== null ? trim($body) : null;

        // Sans compte, le tuteur ne lit pas l'application : SMS obligatoire, avec le texte.
        if (! $fromParent && ! $conversation->parentHasAccount()) {
            $alsoBy ??= MessageChannel::Sms;
        }

        $message = new ConversationMessage(['body' => $body === '' ? null : $body]);
        $message->conversation_id = $conversation->id;
        $message->sender_id = $author->id;
        $message->from_parent = $fromParent;
        $message->channels = $conversation->parentHasAccount() || $fromParent
            ? ($alsoBy ? 'app+'.$alsoBy->value : 'app')
            : $alsoBy->value;
        if ($audio) {
            $message->audio_path = AudioStore::put($audio, 'messages/vocal');
        }
        $message->save();
        $message->setRelation('conversation', $conversation);

        $conversation->last_message_at = $message->created_at;
        $conversation->save();

        // Écrire dans un fil vaut lecture des messages reçus.
        $conversation->messages()->where('from_parent', ! $fromParent)->whereNull('read_at')->update(['read_at' => now()]);

        $fromParent ? $this->notifySchool($conversation, $message) : $this->notifyParent($conversation, $message, $author, $alsoBy);

        return $message;
    }

    /** Les messages de l'autre partie passent à « lu » quand l'utilisateur ouvre le fil. */
    public function markRead(Conversation $conversation, User $reader): void
    {
        $conversation->messages()
            ->where('from_parent', $reader->role !== Role::Parent)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $reader->unreadNotifications()
            ->where('data->conversation_id', $conversation->id)
            ->update(['read_at' => now()]);
    }

    private function notifySchool(Conversation $conversation, ConversationMessage $message): void
    {
        $recipients = $conversation->teacher_id
            ? User::whereKey($conversation->teacher_id)->where('is_active', true)->get()
            : User::whereIn('role', [Role::Admin, Role::Secretariat])->where('is_active', true)->get();

        Notification::send($recipients, new NewConversationMessage($message));
    }

    private function notifyParent(Conversation $conversation, ConversationMessage $message, User $author, ?MessageChannel $alsoBy): void
    {
        $account = $conversation->guardian->user;
        if ($account && $account->is_active) {
            $account->notify(new NewConversationMessage($message));
        }
        if (! $alsoBy) {
            return;
        }

        $outbound = $this->gateway->send($alsoBy, $conversation->guardian->phone, $this->externalText($conversation, $message), 'message', $conversation->student);
        $this->link($outbound, $conversation, $author);
    }

    /**
     * Texte du SMS / WhatsApp. Avec un compte parent : simple alerte, le contenu
     * reste dans l'application. Sans compte : le message lui-même.
     */
    public function externalText(Conversation $conversation, ConversationMessage $message): string
    {
        $signature = config('messages.sms_signature');
        $child = $conversation->student->first_name;
        $from = $conversation->teacher ? $conversation->teacher->name : "l'école";

        if ($conversation->parentHasAccount()) {
            $what = $message->audio_path ? 'un message vocal' : 'un message';

            return SmsText::simplify("{$signature} : {$from} vous a envoyé {$what} au sujet de {$child}. Ouvrez JàngPro pour le lire et répondre.");
        }

        $text = SmsText::simplify("{$signature} ({$child}) : ".($message->body ?? ''));
        if ($message->audio_path) {
            $text .= ' [Message vocal : appelez l\'école pour l\'écouter]';
        }

        return $text;
    }

    private function link(OutboundMessage $outbound, Conversation $conversation, User $author): void
    {
        $outbound->conversation_id = $conversation->id;
        $outbound->sent_by = $author->id;
        $outbound->save();
    }
}
