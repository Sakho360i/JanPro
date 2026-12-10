<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Trimestre d'une année scolaire. */
class Term extends Model
{
    protected $fillable = ['school_year_id', 'number', 'starts_on', 'ends_on', 'report_cards_on'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'report_cards_on' => 'date', 'number' => 'integer'];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    /** « 1er trimestre », « 2e trimestre »… */
    public function getLabelAttribute(): string
    {
        return ($this->number === 1 ? '1er' : $this->number.'e').' trimestre';
    }

    /** Trimestre en cours (ou le dernier commencé) de l'année courante. */
    public static function current(?Carbon $today = null): ?self
    {
        $today ??= Carbon::today();
        $year = SchoolYear::current();
        if (! $year) {
            return null;
        }
        $terms = static::where('school_year_id', $year->id)->orderBy('number')->get();

        return $terms->last(fn (self $t) => $t->starts_on->lte($today)) ?? $terms->first();
    }

    public function isValidatedFor(int $classroomId): bool
    {
        return TermValidation::where('term_id', $this->id)->where('classroom_id', $classroomId)->exists();
    }
}
