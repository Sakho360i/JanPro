<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Matière enseignée dans une classe : coefficient et enseignant chargé des notes. */
class ClassroomSubject extends Model
{
    protected $table = 'classroom_subject';

    // teacher_id n'est pas assignable en masse : l'affectation est un acte de la direction.
    protected $fillable = ['classroom_id', 'subject_id', 'coefficient'];

    protected function casts(): array
    {
        return ['coefficient' => 'integer'];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }
}
