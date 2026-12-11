@extends('layouts.staff')

@section('title', 'Nouvelle annonce · JàngPro')

@section('content')
<div class="top">
    <div>
        <a href="{{ route('admin.annonces.index') }}">← Annonces</a>
        <h1>Envoyer un message aux familles</h1>
    </div>
</div>

<form method="POST" action="{{ route('admin.annonces.store') }}" enctype="multipart/form-data" class="grid-2">
    @csrf
    <section class="card compose">
        <fieldset class="segmented" data-audience>
            <legend>Destinataires</legend>
            @foreach (\App\Models\Announcement::AUDIENCES as $key => $label)
                <input type="radio" id="aud-{{ $key }}" name="audience" value="{{ $key }}" @checked(old('audience', 'ecole') === $key)><label for="aud-{{ $key }}">{{ $label }}</label>
            @endforeach
        </fieldset>
        @error('audience') <p class="error">{{ $message }}</p> @enderror

        <div class="audience-pick" data-audience-for="niveau">
            <label for="level">Niveau</label>
            <select id="level" name="level">
                <option value="">Choisir…</option>
                @foreach ($levels as $level => $count)
                    <option value="{{ $level }}" @selected(old('level') === $level)>{{ $level }} ({{ $count }} élèves)</option>
                @endforeach
            </select>
            @error('level') <p class="error">{{ $message }}</p> @enderror
        </div>
        <div class="audience-pick" data-audience-for="classe">
            <label for="classroom">Classe</label>
            <select id="classroom" name="classroom">
                <option value="">Choisir…</option>
                @foreach ($classrooms as $c)
                    <option value="{{ $c->id }}" @selected((string) old('classroom') === (string) $c->id)>{{ $c->name }} ({{ $c->students_count }} élèves)</option>
                @endforeach
            </select>
            @error('classroom') <p class="error">{{ $message }}</p> @enderror
        </div>

        <label for="title">Titre</label>
        <input id="title" type="text" name="title" maxlength="120" value="{{ old('title') }}" placeholder="Ex. : Réunion des parents samedi 9 h" required>
        @error('title') <p class="error">{{ $message }}</p> @enderror

        <label for="body">Message complet (application)</label>
        <textarea id="body" name="body" rows="7" maxlength="3000" required>{{ old('body') }}</textarea>
        @error('body') <p class="error">{{ $message }}</p> @enderror

        <details class="vocal" @if ($errors->has('audio')) open @endif>
            <summary>🎤 Ajouter un message vocal (facultatif, conseillé pour les parents qui lisent peu)</summary>
            <p class="note tight">Enregistrez l'annonce en wolof ou en français avec le dictaphone du téléphone, puis choisissez le fichier. Les parents l'écoutent dans l'application ; le SMS leur signale qu'il existe.</p>
            <input type="file" name="audio" accept="audio/*" capture>
            @error('audio') <p class="error">{{ $message }}</p> @enderror
        </details>
    </section>

    <section class="card compose">
        <fieldset class="choices">
            <legend>Canaux</legend>
            <label class="choice"><input type="checkbox" checked disabled> Application JàngPro <small>(toujours)</small></label>
            <label class="choice"><input type="checkbox" name="channels[]" value="sms" @checked(in_array('sms', old('channels', []), true))> SMS</label>
            <label class="choice"><input type="checkbox" name="channels[]" value="whatsapp" @checked(in_array('whatsapp', old('channels', []), true))> WhatsApp</label>
        </fieldset>
        @error('channels') <p class="error">{{ $message }}</p> @enderror

        <label for="sms_body">Version courte SMS / WhatsApp</label>
        <textarea id="sms_body" name="sms_body" rows="4" maxlength="320" data-sms-counter="sms_body" data-sms-max="{{ $smsMax }}" data-sms-prefix="{{ config('messages.sms_signature') }} : " placeholder="Ex. : Reunion des parents samedi 14/12 a 9h a l'ecole. Merci de venir.">{{ old('sms_body') }}</textarea>
        <p class="note tight sms-count" aria-live="polite" data-sms-output="sms_body"></p>
        @error('sms_body') <p class="error">{{ $message }}</p> @enderror
        <p class="note tight">Un SMS = 160 caractères. Un seul « ç », « ê », « ô » ou emoji fait tomber le SMS à 70 caractères : ils sont remplacés automatiquement (ç → c, ê → e). Signé « {{ config('messages.sms_signature') }} ».</p>

        @if ($estimate)
            <p class="note">Toute l'école : {{ $estimate['students'] }} élèves, {{ $estimate['families'] }} familles (1 SMS par famille, même avec plusieurs enfants), {{ $estimate['accounts'] }} parent(s) avec l'application.</p>
        @endif

        <button class="btn primary block" type="submit">Envoyer l'annonce</button>
        <p class="note">Simulation : aucun SMS ni WhatsApp réel n'est envoyé, chaque envoi est journalisé dans l'historique.</p>
    </section>
</form>
<script src="{{ asset('js/messages.js') }}" defer></script>
@endsection
