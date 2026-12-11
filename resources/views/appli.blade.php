<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installer l'appli · JàngPro</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @include('pwa.head')
</head>
<body data-sw="{{ asset('sw.js') }}" data-sw-scope="{{ url('/') }}/">
<div class="mobile appli">
    <section class="appli-hero">
        <img src="{{ asset('icons/icon-192.png') }}" alt="" width="64" height="64">
        <h1>JàngPro sur votre téléphone</h1>
        <p>L'appli de {{ config('jangpro.school.name') }} pour les parents et les enseignants. Gratuite, légère (moins de 1 Mo), sans passer par un magasin d'applis.</p>
        <button type="button" class="btn primary block" data-install hidden>Installer l'appli</button>
        <p class="ok" data-installed hidden>✓ L'appli est installée sur ce téléphone.</p>
    </section>

    <section class="card">
        <h2>Sur Android (Chrome)</h2>
        <ol>
            <li>Ouvrez cette page dans <strong>Chrome</strong>.</li>
            <li>Touchez <strong>Installer l'appli</strong> ci-dessus. Si le bouton n'apparaît pas, ouvrez le menu <strong>⋮</strong> puis <strong>Installer l'application</strong> (ou <strong>Ajouter à l'écran d'accueil</strong>).</li>
            <li>L'icône <strong>JàngPro</strong> apparaît avec vos autres applis.</li>
        </ol>
    </section>

    <section class="card">
        <h2>Sur iPhone (Safari)</h2>
        <p class="note tight" data-install-ios hidden>Vous êtes sur iPhone : suivez ces étapes.</p>
        <ol>
            <li>Ouvrez cette page dans <strong>Safari</strong>.</li>
            <li>Touchez le bouton <strong>Partager</strong> (carré avec une flèche).</li>
            <li>Choisissez <strong>Sur l'écran d'accueil</strong>, puis <strong>Ajouter</strong>.</li>
        </ol>
    </section>

    <section class="card">
        <h2>Ce que fait l'appli</h2>
        <ul class="features">
            <li><x-icon name="wallet"/><span><strong>Parents</strong> : mensualités et paiement Wave / Orange Money, reçus, notes et bulletins, absences à justifier, devoirs, emploi du temps, cantine, messages de l'école.</span></li>
            <li><x-icon name="users"/><span><strong>Enseignants</strong> : appel en classe, saisie des notes, cahier de textes, messages aux parents.</span></li>
            <li><x-icon name="devices"/><span><strong>Sans réseau</strong> : les pages déjà ouvertes restent consultables, et l'appel se fait hors-ligne puis part tout seul au retour du réseau.</span></li>
            <li><x-icon name="shield"/><span><strong>Données protégées</strong> : les copies gardées sur le téléphone sont effacées à la déconnexion.</span></li>
        </ul>
    </section>

    <p><a class="btn primary block" href="{{ route('login') }}">Se connecter</a></p>
    <p class="note">Les comptes sont créés par le secrétariat de l'école. <a href="{{ route('inscription.create') }}">Pré-inscrire un enfant</a></p>
</div>
</body>
</html>
