<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Ne rien dire de la technique utilisée (version de PHP…) à un scanner.
        $response->headers->remove('X-Powered-By');
        if (! app()->runningInConsole()) {
            header_remove('X-Powered-By');
        }
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set(
            'Content-Security-Policy',
            "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
            ."object-src 'none'; base-uri 'self'; frame-ancestors 'none'; form-action 'self'"
        );
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        // En HTTPS : le navigateur refuse ensuite toute connexion non chiffrée au site (1 an).
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        // Les pages contiennent des données d'élèves : pas de cache partagé.
        if ($request->user()) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
