<?php

namespace App\Models;

use App\Enums\AbsenceReason;
use App\Enums\JustificationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbsenceJustification extends Model
{
    // Statut et décision ne sont jamais assignables en masse : seule la direction tranche.
    protected $fillable = ['reason', 'comment'];

    protected $attributes = ['status' => 'en_attente'];

    protected function casts(): array
    {
        return ['reason' => AbsenceReason::class, 'status' => JustificationStatus::class, 'reviewed_at' => 'datetime'];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
