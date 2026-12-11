@extends('layouts.staff')

@section('title', 'Nouvelle inscription · JàngPro')

@section('content')
<link rel="stylesheet" href="{{ asset('css/inscriptions.css') }}">
<div class="top">
    <div>
        <div class="date"><a href="{{ route('admin.inscriptions.index') }}">Dossiers d'inscription</a></div>
        <h1>Nouvelle inscription</h1>
    </div>
</div>
<form method="POST" action="{{ route('admin.inscriptions.store') }}" enctype="multipart/form-data" class="receipt">
    @csrf
    @include('inscriptions._fields', ['emailRequired' => false])
    <p><button class="btn primary" type="submit">Créer le dossier</button></p>
    <p class="note">Le dossier s'ouvre ensuite pour choisir la classe et le valider.</p>
</form>
@endsection
