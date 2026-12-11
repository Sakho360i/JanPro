<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Connexion par e-mail et mot de passe. Pas d'inscription libre :
 * les comptes sont créés par l'administration.
 */
class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    /** Échecs tolérés par adresse IP et par heure, tous comptes confondus (essais en série sur plusieurs comptes). Assez haut pour les réseaux mobiles où beaucoup de parents partagent une même adresse IP. */
    private const MAX_FAILURES_PER_IP = 100;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $key = Str::lower($credentials['email']).'|'.$request->ip();
        $ipKey = 'connexion-ip|'.$request->ip();

        $blocked = collect([$key => self::MAX_ATTEMPTS, $ipKey => self::MAX_FAILURES_PER_IP])
            ->filter(fn (int $max, string $k) => RateLimiter::tooManyAttempts($k, $max));
        if ($blocked->isNotEmpty()) {
            $minutes = (int) ceil($blocked->keys()->map(fn (string $k) => RateLimiter::availableIn($k))->max() / 60);
            Log::warning('[sécurité] Connexion bloquée : trop de tentatives.', ['email' => Str::lower($credentials['email']), 'ip' => $request->ip()]);
            throw ValidationException::withMessages([
                'email' => "Trop de tentatives. Réessayez dans {$minutes} min.",
            ]);
        }

        // Un compte désactivé ne peut pas se connecter.
        if (! Auth::attempt([...$credentials, 'is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 15 * 60);
            RateLimiter::hit($ipKey, 60 * 60);
            Log::notice('[sécurité] Échec de connexion.', ['email' => Str::lower($credentials['email']), 'ip' => $request->ip()]);
            throw ValidationException::withMessages([
                'email' => 'Identifiants incorrects.',
            ]);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route($request->user()->role->homeRoute()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
