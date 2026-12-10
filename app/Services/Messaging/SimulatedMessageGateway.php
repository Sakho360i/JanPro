<?php

namespace App\Services\Messaging;

use App\Contracts\MessageGateway;
use App\Enums\MessageChannel;
use App\Models\OutboundMessage;
use App\Models\Student;
use Illuminate\Support\Facades\Log;

/** Aucun envoi réel : le message est journalisé (base + log) avec le statut « simule ». */
class SimulatedMessageGateway implements MessageGateway
{
    public function send(MessageChannel $channel, string $recipient, string $body, string $purpose, ?Student $student = null): OutboundMessage
    {
        $message = OutboundMessage::create([
            'channel' => $channel,
            'recipient' => $recipient,
            'body' => $body,
            'purpose' => $purpose,
            'student_id' => $student?->id,
            'status' => 'simule',
        ]);

        Log::info("[simulation {$channel->value}] {$recipient} : {$body}");

        return $message;
    }
}
