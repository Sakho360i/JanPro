<?php

namespace App\Notifications;

use App\Models\ConversationMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Cloche de l'application : nouveau message dans un fil. */
class NewConversationMessage extends Notification
{
    public function __construct(private ConversationMessage $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $conversation = $this->message->conversation;
        $from = $this->message->from_parent
            ? $conversation->guardian->full_name.' (parent de '.$conversation->student->first_name.')'
            : $conversation->schoolSideLabel();
        $preview = $this->message->body !== null && $this->message->body !== ''
            ? Str::limit($this->message->body, 90)
            : 'Message vocal';

        return [
            'kind' => 'message',
            'title' => "Message de {$from}",
            'text' => $preview,
            'conversation_id' => $conversation->id,
            'url' => route('messages.show', $conversation, absolute: false),
        ];
    }
}
