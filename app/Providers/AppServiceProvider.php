<?php

namespace App\Providers;

use App\Contracts\MessageGateway;
use App\Contracts\PaymentProvider;
use App\Services\Messaging\SimulatedMessageGateway;
use App\Services\Payments\SimulatedPaymentProvider;
use App\Services\Settings\SchoolSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SchoolSettings::class);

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
        // Réglages de l'école saisis par la direction : ils remplacent les valeurs de config/.
        $this->app->make(SchoolSettings::class)->boot();

        // Limite de débit sur toute l'application : un robot qui aspire les pages est freiné,
        // un utilisateur normal ne l'atteint jamais.
        RateLimiter::for('global', function (Request $request) {
            $user = $request->user();
            $limit = $user
                ? Limit::perMinute((int) config('securite.rate.user'))->by('compte:'.$user->id)
                : Limit::perMinute((int) config('securite.rate.guest'))->by('ip:'.$request->ip());

            return $limit->response(function (Request $request) {
                Log::warning('[sécurité] Limite de débit atteinte.', [
                    'ip' => $request->ip(), 'user_id' => $request->user()?->id, 'path' => '/'.ltrim($request->path(), '/'),
                ]);

                return response()->view('errors.429', [], 429, ['Retry-After' => '60']);
            });
        });
    }
}
