<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

/** Activation du compte parent créé à l'inscription : le parent choisit son mot de passe. */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): View
    {
        return view('auth.invitation', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [], ['password' => 'mot de passe']);

        $status = Password::broker('invitations')->reset($data, function (User $user, string $password) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60)); // invalide les anciens « rester connecté »
            $user->save();
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Lien invalide ou expiré. Demandez un nouveau lien au secrétariat.']);
        }

        return redirect()->route('login')->with('status', 'Mot de passe enregistré. Connectez-vous avec votre e-mail.');
    }
}
