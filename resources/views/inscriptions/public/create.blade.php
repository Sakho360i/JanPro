<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pré-inscription · {{ config('jangpro.school.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
</head>
<body>
<main class="public-form">
    <div class="brand"><span class="logo">J</span> JàngPro</div>
    <div class="date">{{ config('jangpro.school.name') }} · {{ config('jangpro.school.city') }}</div>
    <h1>Demande de pré-inscription</h1>
    <p class="lead">Remplissez ce formulaire pour chaque enfant. Le secrétariat étudie la demande et vous contacte par téléphone.
        L'inscription n'est définitive qu'après validation par l'école.</p>

    @if ($years->isEmpty())
        <p class="card">Les inscriptions ne sont pas ouvertes pour le moment. Contactez le secrétariat.</p>
    @else
    <form method="POST" action="{{ route('inscription.store') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="jeton" value="{{ $formToken }}">
        <div class="hp" aria-hidden="true">
            <label for="site_web">Ne pas remplir ce champ</label>
            <input id="site_web" name="site_web" type="text" tabindex="-1" autocomplete="off">
        </div>

        @error('form') <div class="errors" role="alert">{{ $message }}</div> @enderror
        @include('inscriptions._fields', ['emailRequired' => true])

        <div class="card">
            <label class="check">
                <input type="checkbox" name="consentement" value="1" @checked(old('consentement')) required>
                <span>J'accepte que {{ config('jangpro.school.name') }} utilise ces informations pour traiter la demande d'inscription.
                    Elles ne sont vues que par la direction et le secrétariat, et ne sont transmises à personne d'autre.</span>
            </label>
            <p><button class="btn primary" type="submit">Envoyer la demande</button></p>
            <p class="note">Prototype : école et données fictives. Aucun SMS n'est envoyé.</p>
        </div>
    </form>
    @endif
    <p class="note"><a href="{{ route('login') }}">Déjà parent d'élève ? Se connecter</a></p>
</main>
</body>
</html>
