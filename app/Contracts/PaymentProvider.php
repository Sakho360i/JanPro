<?php

namespace App\Contracts;

use App\Enums\PaymentMethod;
use App\Models\PaymentIntent;

/**
 * Prestataire de paiement en ligne (Wave, Orange Money).
 *
 * Flux attendu d'une vraie intégration :
 *  1. initiate() crée la session de paiement chez le prestataire et renvoie
 *     l'URL où envoyer le parent (page Wave, code USSD Orange Money…) ;
 *  2. le prestataire notifie l'école (webhook signé) ; le contrôleur de webhook
 *     vérifie la signature puis appelle PaymentRecorder::completeIntent().
 */
interface PaymentProvider
{
    /** Identifiant court enregistré sur l'intention (ex. "simulation", "wave"). */
    public function name(): string;

    public function supports(PaymentMethod $method): bool;

    /** Démarre le paiement et renvoie l'URL vers laquelle rediriger le parent. */
    public function initiate(PaymentIntent $intent): string;
}
