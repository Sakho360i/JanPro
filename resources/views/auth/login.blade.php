<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion · JàngPro</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @include('pwa.head')
</head>
<body data-sw="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/">
<div class="auth">
    <form class="card" method="POST" action="{{ url('/connexion') }}">
        @csrf
        <div class="brand"><span class="logo">J</span> JàngPro</div>
        <div class="date">{{ config('jangpro.school.name') }}</div>
        @if (session('status'))
            <div class="flash" role="status">{{ session('status') }}</div>
        @endif
        <label for="email">Adresse e-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        @error('email') <div class="error">{{ $message }}</div> @enderror
        <label for="password">Mot de passe</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <label><input type="checkbox" name="remember" value="1"> Rester connecté</label>
        <p><button class="btn primary" type="submit">Se connecter</button></p>
        <p class="note">Les comptes sont créés par le secrétariat de l'école.</p>
        <p class="note"><a href="{{ route('inscription.create') }}">Pré-inscrire un enfant en ligne</a></p>
        <p class="note"><a href="{{ route('appli') }}">Installer l'appli JàngPro sur votre téléphone</a></p>
    </form>
</div>
</body>
</html>
