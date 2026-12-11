<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Demande reçue · {{ config('jangpro.school.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
</head>
<body>
<main class="public-form">
    <div class="brand"><span class="logo">J</span> JàngPro</div>
    <section class="card">
        <h1>Demande reçue</h1>
        @if ($reference)
            <p>Numéro de dossier, à rappeler au secrétariat :</p>
            <p class="ref">{{ $reference }}</p>
        @endif
        <p>Merci. Le secrétariat de {{ config('jangpro.school.name') }} étudie votre demande et vous contactera par téléphone.
            Si l'inscription est validée, vous recevrez un SMS avec le montant des frais d'inscription et le lien pour activer votre espace parent.</p>
        <p><a class="btn" href="{{ route('inscription.create') }}">Inscrire un autre enfant</a></p>
    </section>
</main>
</body>
</html>
