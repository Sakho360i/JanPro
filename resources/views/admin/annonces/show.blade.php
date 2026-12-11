@extends('layouts.staff')

@section('title', $announcement->title.' · JàngPro')

@section('content')
<div class="top">
    <div>
        <a href="{{ route('admin.annonces.index') }}">← Annonces</a>
        <h1>{{ $announcement->title }}</h1>
        <div class="date">{{ $announcement->sent_at?->locale('fr')->isoFormat('dddd D MMMM YYYY, HH:mm') }} · par {{ $announcement->author?->name }} · {{ $announcement->audience_label }}</div>
    </div>
</div>

<div class="kpis">
    <div class="card kpi"><div class="label">Élèves visés</div><div class="value">{{ $announcement->students_count }}</div><div class="sub">{{ $announcement->audience_label }}</div></div>
    <div class="card kpi"><div class="label">Familles</div><div class="value">{{ $announcement->recipients_count }}</div><div class="sub">tuteurs destinataires</div></div>
    <div class="card kpi"><div class="label">Lu dans l'application</div><div class="value">{{ $announcement->read_count }} / {{ $announcement->app_count }}</div><div class="sub">parents ayant un compte</div></div>
    <div class="card kpi"><div class="label">SMS / WhatsApp</div><div class="value">{{ $outbound->total() }}</div><div class="sub">{{ $announcement->channelLabels() }}</div></div>
</div>

<div class="grid-2">
    <section class="card">
        <h2>Message</h2>
        @if ($announcement->audio_path)
            <p><audio controls preload="none" src="{{ route('annonces.audio', $announcement) }}">Message vocal</audio></p>
        @endif
        <div class="text">{!! nl2br(e($announcement->body)) !!}</div>
        @if (array_intersect($announcement->channels, ['sms', 'whatsapp']))
            <h2 class="spaced">Texte envoyé par SMS / WhatsApp</h2>
            <p class="sms-preview">{{ $smsText }}</p>
            <p class="note tight">{{ mb_strlen($smsText) }} caractères · {{ \App\Support\SmsText::segments($smsText) }} SMS par famille</p>
        @endif
    </section>
    <section class="card">
        <h2>Envois SMS / WhatsApp</h2>
        @forelse ($outbound as $o)
            <div class="journal">
                <span class="badge">{{ $o->channel->label() }}</span>
                <span class="note">{{ $o->recipient }} · {{ $o->student?->full_name }}</span>
            </div>
        @empty
            <p class="note tight">Application seulement : aucun SMS ni WhatsApp.</p>
        @endforelse
        @if ($outbound->hasPages())
            <p class="note">
                @if ($outbound->previousPageUrl()) <a href="{{ $outbound->previousPageUrl() }}">← Précédent</a> @endif
                Page {{ $outbound->currentPage() }} / {{ $outbound->lastPage() }}
                @if ($outbound->nextPageUrl()) <a href="{{ $outbound->nextPageUrl() }}">Suivant →</a> @endif
            </p>
        @endif
    </section>
</div>
@endsection
