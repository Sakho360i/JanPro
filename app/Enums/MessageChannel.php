<?php

namespace App\Enums;

enum MessageChannel: string
{
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
    case Appel = 'appel'; // appel téléphonique à passer par le secrétariat

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'SMS',
            self::WhatsApp => 'WhatsApp',
            self::Appel => 'Appel du secrétariat',
        };
    }
}
