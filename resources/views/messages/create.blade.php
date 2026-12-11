@extends($layout)

@section('title', 'Nouveau message · JàngPro')

@section('content')
@php($isParent = auth()->user()->role === \App\Enums\Role::Parent)
<div class="top">
    <div>
        <a href="{{ route('messages.index') }}">← Messages</a>
        <h1>Nouveau message</h1>
    </div>
</div>

@if (! $student)
    <section class="card">
        @if ($isParent)
            <h2>Pour quel enfant ?</h2>
        @else
            <h2>1. Choisir l'élève</h2>
            <form method="GET" action="{{ route('messages.create') }}" class="search-row">
                <label for="q" class="sr-only">Élève</label>
                <input id="q" type="search" name="q" value="{{ request('q') }}" placeholder="Nom, prénom ou matricule" autofocus>
                <button class="btn" type="submit">Chercher</button>
            </form>
        @endif
        <ul class="threads">
            @forelse ($matches as $s)
                <li><a class="thread" href="{{ route('messages.create', ['eleve' => $s->id]) }}">
                    <span class="thread-main"><strong>{{ $s->full_name }}</strong><small>{{ $s->classroom?->name }} · {{ $s->matricule }}</small></span>
                    <span class="thread-meta">Choisir →</span>
                </a></li>
            @empty
                @if (request()->filled('q') || $isParent)
                    <li class="note">Aucun élève trouvé.</li>
                @endif
            @endforelse
        </ul>
    </section>
@else
    <form method="POST" action="{{ route('messages.store') }}" enctype="multipart/form-data" class="card compose">
        @csrf
        <input type="hidden" name="student" value="{{ $student->id }}">
        <p class="note tight">Au sujet de <strong>{{ $student->full_name }}</strong> ({{ $student->classroom?->name }}) · <a href="{{ route('messages.create') }}">changer</a></p>

        @if ($isParent)
            <fieldset class="choices">
                <legend>À qui écrire ?</legend>
                <label class="choice"><input type="radio" name="to" value="direction" @checked(old('to', 'direction') === 'direction')> Direction et secrétariat</label>
                @foreach ($teachers as $t)
                    <label class="choice"><input type="radio" name="to" value="{{ $t->id }}" @checked(old('to') == $t->id)> {{ $t->name }}@if ($t->pivot->subject) <small>({{ $t->pivot->subject }})</small>@endif</label>
                @endforeach
            </fieldset>
            @error('to') <p class="error">{{ $message }}</p> @enderror
        @else
            <fieldset class="choices">
                <legend>Parent destinataire</legend>
                @forelse ($guardians as $g)
                    <label class="choice">
                        <input type="radio" name="guardian" value="{{ $g->id }}" @checked(old('guardian', $loop->first ? $g->id : null) == $g->id)>
                        {{ $g->full_name }} <small>({{ $g->pivot->relationship }}@if ($canSeePhones) · {{ $g->phone }}@endif)</small>
                        @if ($g->user_id) <span class="badge paid">a l'application</span> @else <span class="badge wait">SMS seulement</span> @endif
                    </label>
                @empty
                    <p class="note">Aucun tuteur enregistré pour cet élève.</p>
                @endforelse
            </fieldset>
            @error('guardian') <p class="error">{{ $message }}</p> @enderror
        @endif

        <label for="subject">Objet</label>
        <input id="subject" type="text" name="subject" maxlength="120" value="{{ old('subject') }}" placeholder="Ex. : Rendez-vous, devoirs, santé…" required>
        @error('subject') <p class="error">{{ $message }}</p> @enderror

        @include('messages.partials.compose', ['guardian' => null])

        <button class="btn primary block" type="submit">Envoyer</button>
        <p class="note">Simulation : aucun SMS ni WhatsApp réel n'est envoyé, tout est journalisé.</p>
    </form>
@endif
<script src="{{ asset('js/messages.js') }}" defer></script>
@endsection
