@extends($layout)

@section('title', 'Messages · JàngPro')

@section('content')
<div class="top">
    <div>
        <h1>Messages</h1>
        <div class="date">
            @if (auth()->user()->role === \App\Enums\Role::Parent)
                Écrivez à la direction ou aux enseignants de vos enfants.
            @elseif (auth()->user()->role === \App\Enums\Role::Enseignant)
                Vos échanges avec les parents de vos élèves.
            @elseif (auth()->user()->role === \App\Enums\Role::Secretariat)
                Échanges entre la direction et les familles.
            @else
                Tous les échanges avec les familles (ceux des enseignants en lecture seule).
            @endif
        </div>
    </div>
    <div class="actions">
        <a class="btn primary" href="{{ route('messages.create') }}">Nouveau message</a>
        @if (auth()->user()->isStaff())
            <a class="btn" href="{{ route('admin.annonces.create') }}">Annonce aux familles</a>
        @endif
    </div>
</div>

@if ($announcements->isNotEmpty())
    <section class="card">
        <h2>Annonces de l'école</h2>
        <ul class="threads">
            @foreach ($announcements as $a)
                <li>
                    <a class="thread" href="{{ route('annonces.show', $a) }}">
                        <span class="thread-main">
                            <strong>{{ $a->title }}</strong>
                            <small>{{ \Illuminate\Support\Str::limit($a->body, 80) }}</small>
                        </span>
                        <span class="thread-meta">{{ $a->sent_at?->format('d/m') }}@if ($a->audio_path) <span class="badge">🔊 vocal</span>@endif</span>
                    </a>
                </li>
            @endforeach
        </ul>
    </section>
@endif

<section class="card">
    <h2>Conversations</h2>
    @if ($conversations->isEmpty())
        <p class="note tight">Aucune conversation pour l'instant.</p>
    @else
        <ul class="threads">
            @foreach ($conversations as $c)
                @php($last = $c->latestMessage)
                <li>
                    <a @class(['thread', 'unread' => $c->unread_count > 0]) href="{{ route('messages.show', $c) }}">
                        <span class="thread-main">
                            <strong>{{ $c->subject }}</strong>
                            <small>
                                {{ $c->student->full_name }} ({{ $c->student->classroom?->name }})
                                @if (auth()->user()->role === \App\Enums\Role::Parent)
                                    · avec {{ $c->schoolSideLabel() }}
                                @else
                                    · {{ $c->guardian->full_name }}@if (auth()->user()->isStaff() && $c->teacher) · {{ $c->teacher->name }}@endif
                                    @unless ($c->parentHasAccount()) <span class="badge wait">SMS seulement</span>@endunless
                                @endif
                            </small>
                            @if ($last)
                                <small class="preview">{{ $last->from_parent ? 'Parent' : 'École' }} : {{ $last->body ? \Illuminate\Support\Str::limit($last->body, 70) : '🔊 Message vocal' }}</small>
                            @endif
                        </span>
                        <span class="thread-meta">
                            {{ $c->last_message_at?->isToday() ? $c->last_message_at->format('H:i') : $c->last_message_at?->format('d/m') }}
                            @if ($c->unread_count > 0)<b class="count">{{ $c->unread_count }}</b>@endif
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        @if ($conversations->hasPages())
            <p class="note">
                @if ($conversations->previousPageUrl()) <a href="{{ $conversations->previousPageUrl() }}">← Précédent</a> @endif
                Page {{ $conversations->currentPage() }} / {{ $conversations->lastPage() }}
                @if ($conversations->nextPageUrl()) <a href="{{ $conversations->nextPageUrl() }}">Suivant →</a> @endif
            </p>
        @endif
    @endif
</section>
@endsection
