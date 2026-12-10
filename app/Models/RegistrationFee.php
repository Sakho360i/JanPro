<?php

namespace App\Models;

use App\Enums\EnrolmentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Frais d'inscription d'un niveau pour une année (grille fixée par la direction). */
class RegistrationFee extends Model
{
    protected $fillable = ['school_year_id', 'level', 'new_amount', 'reenrolment_amount'];

    protected function casts(): array
    {
        return ['new_amount' => 'integer', 'reenrolment_amount' => 'integer'];
    }

    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    /** Montant prévu pour une année, un niveau et un type de dossier (défaut de config sinon). */
    public static function amountFor(int $schoolYearId, ?string $level, EnrolmentType $type): int
    {
        $row = $level ? static::where('school_year_id', $schoolYearId)->where('level', $level)->first() : null;
        if ($row) {
            return $type === EnrolmentType::Nouvelle ? $row->new_amount : $row->reenrolment_amount;
        }

        return (int) config('inscriptions.fees.'.$type->value, 0);
    }
}
