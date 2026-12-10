<?php

namespace App\Models;

use App\Enums\MessageChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentReminder extends Model
{
    protected $fillable = ['fee_id', 'channel', 'rule', 'automatic'];

    protected function casts(): array
    {
        return ['channel' => MessageChannel::class, 'automatic' => 'boolean'];
    }

    public function fee(): BelongsTo
    {
        return $this->belongsTo(Fee::class);
    }
}
