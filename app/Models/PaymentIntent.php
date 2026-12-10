<?php

namespace App\Models;

use App\Enums\PaymentIntentStatus;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paiement lancé par un parent auprès d'un prestataire (Wave, Orange Money). */
class PaymentIntent extends Model
{
    protected $fillable = ['amount', 'method', 'provider'];

    protected $attributes = ['status' => 'en_attente'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'method' => PaymentMethod::class,
            'status' => PaymentIntentStatus::class,
            'completed_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    public function isPending(): bool
    {
        return $this->status === PaymentIntentStatus::EnAttente;
    }
}
