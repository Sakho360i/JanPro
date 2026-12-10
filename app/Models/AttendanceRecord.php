<?php

namespace App\Models;

use App\Enums\AttendanceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class AttendanceRecord extends Model
{
    protected $fillable = ['student_id', 'date', 'status'];

    protected function casts(): array
    {
        return ['date' => 'date', 'status' => AttendanceStatus::class, 'parent_notified_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'attendance_session_id');
    }

    public function justification(): HasOne
    {
        return $this->hasOne(AbsenceJustification::class);
    }
}
