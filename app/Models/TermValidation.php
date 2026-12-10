<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TermValidation extends Model
{
    protected $fillable = ['classroom_id', 'term_id'];

    protected function casts(): array
    {
        return ['validated_at' => 'datetime'];
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
