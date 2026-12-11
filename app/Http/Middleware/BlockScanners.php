<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bouclier contre les scans automatisés : un robot (ou un agent IA) qui cherche des failles
 * essaie des adresses qu'un vrai utilisateur n'ouvre jamais (/wp-admin, /.env, /phpmyadmin…).
 * Chaque essai reçoit une page 404 neutre et est noté ; après quelques essais, l'adresse IP
 * est bloquée pour toute l'application pendant un moment (15 min par défaut, court exprès :
 * sur les réseaux mobiles, plusieurs parents peuvent partager l'adresse d'un robot).
 */
class BlockScanners
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        $banKey = 'securite:ban:'.$ip;

        if (Cache::has($banKey)) {
            return $this->denied(403);
        }

        if ($this->isProbe($request)) {
            $probeKey = 'securite:sondes:'.$ip;
            RateLimiter::hit($probeKey, 10 * 60);
            $count = RateLimiter::attempts($probeKey);

            Log::notice('[sécurité] Sonde de scanner refusée.', [
                'ip' => $ip, 'method' => $request->method(), 'path' => '/'.ltrim($request->path(), '/'),
                'agent' => mb_substr((string) $request->userAgent(), 0, 200), 'count' => $count,
            ]);

            if ($count >= config('securite.probes_before_ban')) {
                Cache::put($banKey, true, now()->addMinutes(config('securite.ban_minutes')));
                RateLimiter::clear($probeKey);
                Log::warning('[sécurité] Adresse IP bloquée : scan automatisé détecté.', [
                    'ip' => $ip, 'minutes' => config('securite.ban_minutes'),
                ]);
            }

            return $this->denied(404);
        }

        return $next($request);
    }

    private function isProbe(Request $request): bool
    {
        $path = '/'.ltrim(rawurldecode($request->getPathInfo()), '/');
        if (in_array($path, config('securite.allowed_php'), true)) {
            return false;
        }
        $query = rawurldecode((string) $request->getQueryString());

        foreach (config('securite.probe_patterns') as $pattern) {
            if (preg_match($pattern, $path) || ($query !== '' && preg_match($pattern, $query))) {
                return true;
            }
        }

        return false;
    }

    /** Réponse sèche, identique pour toutes les sondes : rien sur le serveur, rien sur l'application. */
    private function denied(int $status): Response
    {
        return response($status === 404 ? 'Page introuvable.' : 'Accès refusé.', $status, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
