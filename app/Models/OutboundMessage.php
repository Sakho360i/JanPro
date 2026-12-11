<?php

namespace App\Models;

use App\Enums\MessageChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal des messages sortants. En simulation, rien ne quitte le serveur. */
class OutboundMessage extends Model
{
    protected $fillable = ['channel', 'recipient', 'body', 'purpose', 'student_id', 'status', 'provider_reference', 'announcement_id', 'conversation_id', 'sent_by'];

    /** Libellés des motifs d'envoi (historique centralisé). */
    public const PURPOSES = [
        'relance' => 'Relance de paiement',
        'recu' => 'Reçu',
        'absence' => 'Absence / retard',
        'annonce' => 'Annonce',
        'message' => 'Message',
    ];

    protected function casts(): array
    {
        return ['channel' => MessageChannel::class];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function purposeLabel(): string
    {
        return self::PURPOSES[$this->purpose] ?? $this->purpose;
    }
}
