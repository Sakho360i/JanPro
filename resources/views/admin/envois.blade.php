@extends('layouts.staff')

@section('title', 'Historique des envois · JàngPro')

@section('content')
<div class="top">
    <div>
        <h1>Historique des envois</h1>
        <div class="date">Tous les SMS, WhatsApp et appels à passer : relances, reçus, absences, annonces, messages.</div>
    </div>
</div>

<form method="GET" action="{{ route('admin.envois') }}" class="card filters">
    <div>
        <label for="canal">Canal</label>
        <select id="canal" name="canal">
            <option value="">Tous</option>
            @foreach ($channels as $c)
                <option value="{{ $c->value }}" @selected(($filters['canal'] ?? '') === $c->value)>{{ $c->label() }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label for="motif">Motif</label>
        <select id="motif" name="motif">
            <option value="">Tous</option>
            @foreach ($purposes as $key => $label)
                <option value="{{ $key }}" @selected(($filters['motif'] ?? '') === $key)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div><label for="du">Du</label><input id="du" type="date" name="du" value="{{ $filters['du'] ?? '' }}"></div>
    <div><label for="au">Au</label><input id="au" type="date" name="au" value="{{ $filters['au'] ?? '' }}"></div>
    <div><label for="q">Élève ou numéro</label><input id="q" type="search" name="q" value="{{ $filters['q'] ?? '' }}"></div>
    <div class="filters-go"><button class="btn primary" type="submit">Filtrer</button></div>
</form>

<p class="note">
    {{ $messages->total() }} envoi(s)
    @foreach ($totals as $channel => $n)
        · {{ \App\Enums\MessageChannel::tryFrom($channel)?->label() ?? $channel }} : {{ $n }}
    @endforeach
</p>

<section class="card flush">
    <table>
        <thead><tr><th>Date</th><th>Canal</th><th>Motif</th><th>Destinataire</th><th>Message</th><th>Envoyé par</th><th>Statut</th></tr></thead>
        <tbody>
        @forelse ($messages as $m)
            <tr>
                <td class="nowrap">{{ $m->created_at->format('d/m H:i') }}</td>
                <td><span class="badge">{{ $m->channel->label() }}</span></td>
                <td>
                    {{ $m->purposeLabel() }}
                    @if ($m->announcement) <br><a href="{{ route('annonces.show', $m->announcement) }}"><small>{{ \Illuminate\Support\Str::limit($m->announcement->title, 30) }}</small></a>@endif
                    @if ($m->conversation_id) <br><a href="{{ route('messages.show', $m->conversation_id) }}"><small>voir la conversation</small></a>@endif
                </td>
                <td class="nowrap">{{ $m->recipient }}@if ($m->student)<br><small class="note">{{ $m->student->full_name }} · {{ $m->student->classroom?->name }}</small>@endif</td>
                <td>{{ \Illuminate\Support\Str::limit($m->body, 120) }}</td>
                <td>{{ $m->sender?->name ?? '—' }}</td>
                <td>{{ $m->status === 'simule' ? 'Simulé' : $m->status }}</td>
            </tr>
        @empty
            <tr><td colspan="7">Aucun envoi pour ces critères.</td></tr>
        @endforelse
        </tbody>
    </table>
    @if ($messages->hasPages())
        <div class="pager">
            <span>@if ($messages->previousPageUrl()) <a href="{{ $messages->previousPageUrl() }}">← Précédent</a> @endif</span>
            <span class="note">Page {{ $messages->currentPage() }} / {{ $messages->lastPage() }}</span>
            <span>@if ($messages->nextPageUrl()) <a href="{{ $messages->nextPageUrl() }}">Suivant →</a> @endif</span>
        </div>
    @endif
</section>
<p class="note">Simulation : rien n'est réellement envoyé. « — » = envoi du système (relances automatiques, appel, reçus).</p>
@endsection
