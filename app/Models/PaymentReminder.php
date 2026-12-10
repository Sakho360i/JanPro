<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentReminder extends Model
{
    protected $fillable = ['fee_id', 'channel'];

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }
}
