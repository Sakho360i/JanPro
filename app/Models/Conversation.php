<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fil de discussion entre l'école et un tuteur au sujet d'un enfant.
 * Côté école : la direction et le secrétariat (teacher_id null) ou un enseignant.
 */
class Conversation extends Model
{
    protected $fillable = ['student_id', 'guardian_id', 'teacher_id', 'subject'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class)->orderBy('created_at')->orderBy('id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ConversationMessage::class)->latestOfMany();
    }

    /** Interlocuteur côté école, tel que le parent le voit. */
    public function schoolSideLabel(): string
    {
        return $this->teacher ? $this->teacher->name.' (enseignant)' : 'Direction et secrétariat';
    }

    /** Le tuteur peut-il lire et répondre dans l'application ? */
    public function parentHasAccount(): bool
    {
        return $this->guardian?->user_id !== null;
    }

    /**
     * Fils que l'utilisateur peut voir (refus par défaut) :
     * - direction : tous ; secrétariat : ceux adressés à la direction ;
     * - enseignant : les siens, pour un élève encore dans une de ses classes ;
     * - parent : ceux de sa fiche tuteur, pour un enfant encore rattaché.
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            Role::Admin => $query,
            Role::Secretariat => $query->whereNull('teacher_id'),
            Role::Enseignant => $query->where('teacher_id', $user->id)
                ->whereHas('student', fn (Builder $s) => $s->visibleTo($user)),
            Role::Parent => $query->whereHas('guardian', fn (Builder $g) => $g->where('user_id', $user->id))
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('guardian_student')
                    ->whereColumn('guardian_student.guardian_id', 'conversations.guardian_id')
                    ->whereColumn('guardian_student.student_id', 'conversations.student_id')),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** Messages non lus par l'utilisateur (ceux écrits par l'autre partie). */
    public function scopeWithUnreadFor(Builder $query, User $user): Builder
    {
        $fromParent = $user->role !== Role::Parent;

        return $query->withCount(['messages as unread_count' => fn (Builder $m) => $m
            ->where('from_parent', $fromParent)->whereNull('read_at')]);
    }
}
