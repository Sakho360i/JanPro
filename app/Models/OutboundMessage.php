<?php

namespace App\Models;

use App\Enums\MessageChannel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Journal des messages sortants. En simulation, rien ne quitte le serveur. */
class OutboundMessage extends Model
{
    protected $fillable = ['channel', 'recipient', 'body', 'purpose', 'student_id', 'status', 'provider_reference'];

    protected function casts(): array
    {
        return ['channel' => MessageChannel::class];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
