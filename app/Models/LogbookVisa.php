<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Visa de la direction sur une semaine du cahier de textes d'une classe. */
class LogbookVisa extends Model
{
    // classroom_id, week_start, signed_by et signed_at sont posés par le contrôleur.
    protected $fillable = ['comment'];

    protected function casts(): array
    {
        return ['week_start' => 'date', 'signed_at' => 'datetime'];
    }

    public function classroom(): BelongsTo
    {
        return $this->belongsTo(Classroom::class);
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by');
    }
}
