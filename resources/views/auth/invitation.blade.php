<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Activer mon espace parent · JàngPro</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="auth">
    <form class="card" method="POST" action="{{ route('invitation.store') }}">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="brand"><span class="logo">J</span> JàngPro</div>
        <div class="date">{{ config('jangpro.school.name') }}</div>
        <h2>Activer mon espace parent</h2>
        <label for="email">Adresse e-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email', $email) }}" required autocomplete="username">
        @error('email') <div class="error">{{ $message }}</div> @enderror
        <label for="password">Choisissez un mot de passe (8 caractères au moins)</label>
        <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
        @error('password') <div class="error">{{ $message }}</div> @enderror
        <label for="password_confirmation">Confirmez le mot de passe</label>
        <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
        <p><button class="btn primary" type="submit">Activer</button></p>
    </form>
</div>
</body>
</html>
