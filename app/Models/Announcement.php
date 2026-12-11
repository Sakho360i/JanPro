<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Annonce de l'école à toutes les familles, à un niveau ou à une classe. */
class Announcement extends Model
{
    /** Canaux proposés. « app » est toujours inclus : l'annonce reste lisible dans l'application. */
    public const CHANNELS = ['app' => 'Application', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp'];

    public const AUDIENCES = ['ecole' => "Toute l'école", 'niveau' => 'Un niveau', 'classe' => 'Une classe'];

    protected $fillable = ['title', 'body', 'sms_body', 'audience', 'audience_value', 'audience_label', 'channels'];

    protected function casts(): array
    {
        return ['channels' => 'array', 'sent_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(AnnouncementRecipient::class);
    }

    public function outboundMessages(): HasMany
    {
        return $this->hasMany(OutboundMessage::class);
    }

    public function channelLabels(): string
    {
        return collect($this->channels)->map(fn ($c) => self::CHANNELS[$c] ?? $c)->implode(' + ');
    }
}
