@extends($layout)

@section('title', 'Notifications · JàngPro')

@section('content')
<div class="top">
    <div><h1>Notifications</h1></div>
    @if ($notifications->whereNull('read_at')->isNotEmpty())
        <form method="POST" action="{{ route('notifications.read') }}">
            @csrf
            <button class="btn" type="submit">Tout marquer comme lu</button>
        </form>
    @endif
</div>
<section class="card">
    <ul class="threads">
        @forelse ($notifications as $n)
            <li>
                <a @class(['thread', 'unread' => $n->read_at === null]) href="{{ route('notifications.open', $n->id) }}">
                    <span class="thread-main">
                        <strong>{{ ($n->data['kind'] ?? '') === 'annonce' ? '📢' : '✉️' }} {{ $n->data['title'] ?? 'Notification' }}</strong>
                        <small>{{ $n->data['text'] ?? '' }}</small>
                    </span>
                    <span class="thread-meta">{{ $n->created_at->isToday() ? $n->created_at->format('H:i') : $n->created_at->format('d/m') }}</span>
                </a>
            </li>
        @empty
            <li class="note">Aucune notification.</li>
        @endforelse
    </ul>
</section>
@endsection
