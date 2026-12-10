<?php

namespace App\Contracts;

use App\Enums\MessageChannel;
use App\Models\OutboundMessage;
use App\Models\Student;

/**
 * Envoi de messages aux familles (SMS, WhatsApp, appel à passer).
 * Pour brancher un vrai fournisseur (Orange SMS API, WhatsApp Business…),
 * créer une implémentation qui envoie puis journalise via OutboundMessage.
 */
interface MessageGateway
{
    public function send(MessageChannel $channel, string $recipient, string $body, string $purpose, ?Student $student = null): OutboundMessage;
}
