@extends('layouts.mobile')

@section('title', $announcement->title.' · JàngPro')

@section('content')
<p><a href="{{ route('messages.index') }}">← Messages</a></p>
<section class="card">
    <p class="note tight">Annonce de l'école · {{ $announcement->sent_at?->locale('fr')->isoFormat('D MMMM YYYY') }}</p>
    <h1>{{ $announcement->title }}</h1>
    @if ($announcement->audio_path)
        <p><audio controls preload="none" src="{{ route('annonces.audio', $announcement) }}">Message vocal</audio></p>
    @endif
    <div class="text">{!! nl2br(e($announcement->body)) !!}</div>
</section>
<p><a class="btn block" href="{{ route('messages.create') }}">Écrire à l'école</a></p>
@endsection
