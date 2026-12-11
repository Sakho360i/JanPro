@extends('layouts.staff')

@section('title', 'Annonces · JàngPro')

@section('content')
<div class="top">
    <div><h1>Annonces aux familles</h1><div class="date">École, niveau ou classe · application, SMS, WhatsApp</div></div>
    <a class="btn primary" href="{{ route('admin.annonces.create') }}">Nouvelle annonce</a>
</div>
<section class="card">
    <table>
        <thead><tr><th>Date</th><th>Annonce</th><th>Destinataires</th><th>Canaux</th><th class="num">Familles</th><th class="num">Lu dans l'app</th><th class="num">SMS / WhatsApp</th></tr></thead>
        <tbody>
        @forelse ($announcements as $a)
            <tr>
                <td class="nowrap">{{ $a->sent_at?->format('d/m H:i') }}</td>
                <td class="strong"><a href="{{ route('annonces.show', $a) }}">{{ $a->title }}</a>@if ($a->audio_path) <span class="badge">🔊</span>@endif<br><small class="note">par {{ $a->author?->name }}</small></td>
                <td>{{ $a->audience_label }}</td>
                <td>{{ $a->channelLabels() }}</td>
                <td class="num">{{ $a->recipients_count }}</td>
                <td class="num">{{ $a->read_count }} / {{ $a->app_count }}</td>
                <td class="num">{{ $a->outbound_messages_count }}</td>
            </tr>
        @empty
            <tr><td colspan="7">Aucune annonce envoyée.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($announcements->hasPages())
        <p class="note">
            @if ($announcements->previousPageUrl()) <a href="{{ $announcements->previousPageUrl() }}">← Précédent</a> @endif
            Page {{ $announcements->currentPage() }} / {{ $announcements->lastPage() }}
            @if ($announcements->nextPageUrl()) <a href="{{ $announcements->nextPageUrl() }}">Suivant →</a> @endif
        </p>
    @endif
</section>
@endsection
