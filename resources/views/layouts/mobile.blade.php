<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'JàngPro')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div class="mobile">
    <div class="date">{{ config('jangpro.school.name') }}</div>
    @yield('content')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="btn">Se déconnecter</button>
    </form>
</div>
</body>
</html>
