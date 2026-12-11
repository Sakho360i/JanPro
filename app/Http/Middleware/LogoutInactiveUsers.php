<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte désactivé par l'école perd l'accès tout de suite, même s'il avait
 * une session ouverte ou coché « rester connecté » : on le déconnecte à sa
 * prochaine requête, sur toutes les pages (pas seulement celles filtrées par rôle).
 */
class LogoutInactiveUsers
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            Log::warning('[sécurité] Session fermée : compte désactivé.', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(401);
            }

            return redirect()->route('login')->withErrors(['email' => 'Ce compte a été désactivé. Contactez le secrétariat.']);
        }

        return $next($request);
    }
}
