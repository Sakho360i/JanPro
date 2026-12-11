<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') · JàngPro</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
{{-- Page d'erreur volontairement sobre : aucun détail technique (ni version, ni chemin, ni message interne). --}}
<div class="auth">
    <div class="card">
        <div class="brand"><span class="logo">J</span> JàngPro</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <p><a class="btn primary block" href="{{ url('/') }}">Revenir à l'accueil</a></p>
    </div>
</div>
</body>
</html>
