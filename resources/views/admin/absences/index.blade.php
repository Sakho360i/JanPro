@extends('layouts.staff')
@use('App\Enums\JustificationStatus')

@section('title', 'Vie scolaire · JàngPro')

@section('content')
@php($done = $sessions->count())
<div class="top">
    <div>
        <div class="date">{{ ucfirst($day->locale('fr')->isoFormat('dddd D MMMM YYYY')) }}</div>
        <h1>Vie scolaire · appels et absences</h1>
    </div>
    <form method="GET" action="{{ route('admin.absences.index') }}" class="actions">
        <label for="date" class="sr-only">Jour</label>
        <input id="date" type="date" name="date" value="{{ $day->toDateString() }}" max="{{ now()->toDateString() }}">
        <button class="btn" type="submit">Afficher</button>
    </form>
</div>

<div class="kpis">
    <div class="card kpi"><div class="label">Appels faits</div><div class="value">{{ $done }} / {{ $classrooms->count() }}</div><div class="sub">classes</div></div>
    <div class="card kpi @if ($missing->where('status.value', 'absent')->count()) alert @endif"><div class="label">Absents</div><div class="value">{{ $missing->where('status.value', 'absent')->count() }}</div><div class="sub">{{ $missing->whereNotNull('parent_notified_at')->count() }} familles prévenues par SMS (absents et retards)</div></div>
    <div class="card kpi"><div class="label">Retards</div><div class="value">{{ $missing->where('status.value', 'retard')->count() }}</div><div class="sub">ce jour</div></div>
    <div class="card kpi"><div class="label">Justificatifs à examiner</div><div class="value">{{ $pendingCount }}</div><div class="sub">tous jours confondus</div></div>
</div>

<div class="grid-2">
    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>Justificatifs à examiner</h2>@if ($pendingCount > $pending->count())<span class="note">les {{ $pending->count() }} plus anciens sur {{ $pendingCount }}</span>@endif</div>
            <table>
                <thead><tr><th>Élève</th><th>Jour</th><th>Motif</th><th></th></tr></thead>
                <tbody>
                @forelse ($pending as $j)
                    <tr>
                        <td class="strong">{{ $j->record->student->full_name }}<br><small class="note">{{ $j->record->student->classroom?->name }} · {{ $j->record->status->label() }}</small></td>
                        <td class="nowrap">{{ $j->record->date->format('d/m') }}</td>
                        <td>{{ $j->reason->label() }}@if ($j->comment)<br><small class="note">« {{ $j->comment }} »</small>@endif</td>
                        <td>
                            <div class="actions">
                                <form method="POST" action="{{ route('admin.absences.review', $j->record) }}">
                                    @csrf
                                    <button class="btn small" name="decision" value="{{ JustificationStatus::Acceptee->value }}">Accepter</button>
                                </form>
                                <form method="POST" action="{{ route('admin.absences.review', $j->record) }}">
                                    @csrf
                                    <button class="btn small ghost" name="decision" value="{{ JustificationStatus::Refusee->value }}">Refuser</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4">Aucun justificatif en attente.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>

        <section class="card">
            <div class="card-head"><h2>Absents et retards du jour</h2></div>
            <table>
                <thead><tr><th>Élève</th><th>Classe</th><th>Statut</th><th>Parent prévenu</th><th>Justification</th></tr></thead>
                <tbody>
                @forelse ($missing as $r)
                    <tr>
                        <td class="strong"><a href="{{ route('students.show', $r->student) }}">{{ $r->student->full_name }}</a></td>
                        <td>{{ $r->student->classroom?->name }}</td>
                        <td><span class="badge {{ $r->status->value === 'absent' ? 'late' : 'wait' }}">{{ $r->status->labelFor($r->student->gender) }}</span></td>
                        <td>{{ $r->parent_notified_at ? 'SMS à '.$r->parent_notified_at->format('G \h i') : '—' }}</td>
                        <td>
                            @if ($r->justification)
                                <span class="badge {{ $r->justification->status->badge() }}">{{ $r->justification->status->label() }}</span>
                            @else
                                <span class="note">Non justifiée</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">Aucune absence ni aucun retard enregistré ce jour.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>

    <div class="stack">
        <section class="card">
            <div class="card-head"><h2>Appel par classe</h2></div>
            <table>
                <thead><tr><th>Classe</th><th>Appel</th><th class="num">Abs.</th><th class="num">Ret.</th></tr></thead>
                <tbody>
                @foreach ($classrooms as $c)
                    @php($s = $sessions->get($c->id))
                    <tr>
                        <td class="strong">{{ $c->name }}</td>
                        <td>
                            @if ($s)
                                <span class="badge paid">{{ $s->taken_at->format('G \h i') }}</span> <small class="note">{{ $s->teacher?->name }}</small>
                            @else
                                <span class="badge wait">Pas encore fait</span>
                            @endif
                        </td>
                        <td class="num">{{ $s?->absent_count ?? '—' }}</td>
                        <td class="num">{{ $s?->late_count ?? '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </section>

        <section class="card">
            <div class="card-head"><h2>À surveiller (30 jours)</h2></div>
            <table>
                <thead><tr><th>Élève</th><th class="num">Absences</th><th class="num">Non justifiées</th></tr></thead>
                <tbody>
                @forelse ($frequent as $f)
                    <tr>
                        <td><a href="{{ route('students.show', $f->id) }}">{{ $f->first_name }} {{ $f->last_name }}</a><br><small class="note">{{ $f->classroom_name }}</small></td>
                        <td class="num">{{ $f->absences }}</td>
                        <td class="num">{{ $f->unjustified }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">Aucun élève avec au moins 2 absences.</td></tr>
                @endforelse
                </tbody>
            </table>
            <p class="note">Les SMS aux parents sont simulés : ils sont seulement journalisés.</p>
        </section>
    </div>
</div>
@endsection
