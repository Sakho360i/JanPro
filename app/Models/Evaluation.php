<?php

namespace App\Models;

use App\Enums\EvaluationKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Evaluation extends Model
{
    // classroom_id, subject_id, scale et created_by sont fixés par le code, jamais par le formulaire.
    protected $fillable = ['kind', 'title', 'held_on'];

    protected function casts(): array
    {
        return ['kind' => EvaluationKind::class, 'held_on' => 'date', 'scale' => 'integer'];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function grades(): HasMany
    {
        return $this->hasMany(Grade::class);
    }

    /** Ex. « Composition · dictée ». */
    public function getLabelAttribute(): string
    {
        return $this->kind->label().($this->title ? ' · '.$this->title : '');
    }

    public function assignment(): ?ClassroomSubject
    {
        return ClassroomSubject::where('classroom_id', $this->classroom_id)->where('subject_id', $this->subject_id)->first();
    }

    /** Notes verrouillées une fois les résultats du trimestre validés pour la classe. */
    public function isLocked(): bool
    {
        return TermValidation::where('term_id', $this->term_id)->where('classroom_id', $this->classroom_id)->exists();
    }
}
