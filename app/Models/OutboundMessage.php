<?php

namespace App\Models;

use App\Enums\MessageChannel;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
        'inscription' => 'Inscription',
        'transport' => 'Transport scolaire',
    ];

    /**
     * Le lien d'activation d'un compte parent ne doit pas rester lisible dans
     * l'historique des envois (le personnel pourrait activer le compte à la
     * place du parent) : le jeton est masqué dans le journal.
     */
    protected function body(): Attribute
    {
        return Attribute::make(set: fn (?string $value) => $value === null ? null
            : preg_replace('#(/activer-mon-compte/)[A-Za-z0-9]+#', '$1[masqué]', $value));
    }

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
