<?php

namespace App\Models;

use App\Enums\EnrolmentSource;
use App\Enums\EnrolmentStatus;
use App\Enums\EnrolmentType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dossier d'inscription ou de réinscription. Seules les données saisies par la
 * famille sont assignables en masse ; statut, décision, élève et classe se
 * fixent explicitement par le code.
 */
class EnrolmentApplication extends Model
{
    protected $fillable = [
        'school_year_id', 'desired_level',
        'first_name', 'last_name', 'birth_date', 'gender', 'previous_school',
        'guardian_first_name', 'guardian_last_name', 'guardian_phone', 'guardian_email', 'relationship', 'message',
    ];

    protected $attributes = ['status' => 'en_attente'];

    protected function casts(): array
    {
        return [
            'type' => EnrolmentType::class,
            'source' => EnrolmentSource::class,
            'status' => EnrolmentStatus::class,
            'birth_date' => 'date',
            'reviewed_at' => 'datetime',
            'applied_at' => 'datetime',
        ];
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function getGuardianNameAttribute(): string
    {
        return "{$this->guardian_first_name} {$this->guardian_last_name}";
    }

    public function isPending(): bool
    {
        return $this->status === EnrolmentStatus::EnAttente;
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class);
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(EnrolmentDocument::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', EnrolmentStatus::EnAttente->value);
    }
}
