<?php

namespace App\Models;

use App\Enums\EnrolmentDocumentKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce jointe d'un dossier, stockée sur le disque privé sous un nom aléatoire. */
class EnrolmentDocument extends Model
{
    protected $fillable = ['kind', 'original_name', 'path', 'mime', 'size', 'sha256'];

    protected function casts(): array
    {
        return ['kind' => EnrolmentDocumentKind::class, 'size' => 'integer'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(EnrolmentApplication::class, 'enrolment_application_id');
    }
}
