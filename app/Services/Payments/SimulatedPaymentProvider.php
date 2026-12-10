<?php

namespace App\Services\Payments;

use App\Contracts\PaymentProvider;
use App\Enums\PaymentMethod;
use App\Models\PaymentIntent;

/**
 * Remplace Wave et Orange Money dans le prototype : le parent est envoyé vers
 * une page interne qui imite la confirmation du prestataire. Aucun argent ne circule.
 */
class SimulatedPaymentProvider implements PaymentProvider
{
    public function name(): string
    {
        return 'simulation';
    }

    public function supports(PaymentMethod $method): bool
    {
        return $method !== PaymentMethod::Especes;
    }

    public function initiate(PaymentIntent $intent): string
    {
        return route('parent.payments.show', $intent);
    }
}
