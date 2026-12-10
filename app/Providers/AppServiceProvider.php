<?php

namespace App\Providers;

use App\Contracts\MessageGateway;
use App\Contracts\PaymentProvider;
use App\Services\Messaging\SimulatedMessageGateway;
use App\Services\Payments\SimulatedPaymentProvider;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Seule la simulation existe. Ajouter ici les pilotes réels (wave, orange_money, sms…).
        $this->app->bind(MessageGateway::class, fn () => match (config('jangpro.messaging.driver')) {
            'simulation' => new SimulatedMessageGateway,
            default => throw new InvalidArgumentException('Pilote de messagerie inconnu.'),
        });

        $this->app->bind(PaymentProvider::class, fn () => match (config('jangpro.payments.driver')) {
            'simulation' => new SimulatedPaymentProvider,
            default => throw new InvalidArgumentException('Pilote de paiement inconnu.'),
        });
    }

    public function boot(): void
    {
        //
    }
}
