@extends($layout)

@section('title', $conversation->subject.' · JàngPro')

@section('content')
<div class="top">
    <div>
        <a href="{{ route('messages.index') }}">← Messages</a>
        <h1>{{ $conversation->subject }}</h1>
        <div class="date">
            {{ $conversation->student->full_name }} ({{ $conversation->student->classroom?->name }})
            @if ($isParent)
                · avec {{ $conversation->schoolSideLabel() }}
            @else
                · {{ $conversation->guardian->full_name }}@if ($canSeePhones) ({{ $conversation->guardian->phone }})@endif
                · {{ $conversation->schoolSideLabel() }}
            @endif
        </div>
    </div>
</div>

<section class="card">
    <ol class="bubbles">
        @foreach ($conversation->messages as $m)
            <li @class(['bubble', 'mine' => $m->from_parent === $isParent])>
                <div class="who">
                    {{ $m->from_parent ? $conversation->guardian->full_name : ($m->sender?->name ?? "L'école") }}
                    · {{ $m->created_at->locale('fr')->isoFormat('D MMM HH:mm') }}
                </div>
                @if ($m->body)<div class="text">{!! nl2br(e($m->body)) !!}</div>@endif
                @if ($m->audio_path)
                    <audio controls preload="none" src="{{ route('messages.audio', [$conversation, $m]) }}">Message vocal</audio>
                @endif
                <div class="meta">
                    @if (! $m->from_parent && $m->channels !== 'app')
                        <span class="badge">{{ str_replace(['app+', 'sms', 'whatsapp', 'app'], ['App + ', 'SMS', 'WhatsApp', 'App'], $m->channels) }}</span>
                    @endif
                    @if ($m->from_parent === $isParent && $m->read_at)
                        <span class="note">Lu</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>

@if ($canReply)
    <form method="POST" action="{{ route('messages.reply', $conversation) }}" enctype="multipart/form-data" class="card compose">
        @csrf
        <h2>Répondre</h2>
        @include('messages.partials.compose', ['guardian' => $conversation->guardian])
        <button class="btn primary block" type="submit">Envoyer</button>
    </form>
    <script src="{{ asset('js/messages.js') }}" defer></script>
@else
    <p class="note">Conversation d'un enseignant : la direction la consulte en lecture seule.</p>
@endif
@endsection
