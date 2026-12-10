@extends('layouts.mobile')

@section('title', 'Absences et retards · JàngPro')

@section('content')
<p><a href="{{ route('parent.accueil') }}">‹ Accueil</a></p>
<h1>Absences et retards</h1>

@forelse ($children as $child)
    <section class="card">
        <h2>{{ $child->first_name }} · {{ $child->classroom?->name }}</h2>
        @forelse ($child->attendanceRecords as $record)
            @php($j = $record->justification)
            <div class="absence">
                <p class="absence-head">
                    <strong>{{ ucfirst($record->date->locale('fr')->isoFormat('dddd D MMMM')) }}</strong>
                    <span class="badge {{ $record->status->value === 'absent' ? 'late' : 'wait' }}">{{ $record->status->labelFor($child->gender) }}</span>
                    @if ($j)
                        <span class="badge {{ $j->status->badge() }}">{{ $j->status->label() }}</span>
                    @endif
                </p>
                @if ($j)
                    <p class="note tight">Motif : {{ $j->reason->label() }}@if ($j->comment) · « {{ $j->comment }} »@endif</p>
                @endif
                @can('justify', $record)
                    <details @if (! $j) open @endif>
                        <summary>{{ $j ? 'Modifier le justificatif' : 'Justifier' }}</summary>
                        <form method="POST" action="{{ route('parent.absences.justify', $record) }}">
                            @csrf
                            <label for="reason-{{ $record->id }}">Motif</label>
                            <select id="reason-{{ $record->id }}" name="reason" required>
                                @foreach ($reasons as $reason)
                                    <option value="{{ $reason->value }}" @selected($j?->reason === $reason)>{{ $reason->label() }}</option>
                                @endforeach
                            </select>
                            <label for="comment-{{ $record->id }}">Commentaire (facultatif)</label>
                            <textarea id="comment-{{ $record->id }}" name="comment" maxlength="500" rows="2">{{ $j?->comment }}</textarea>
                            <button type="submit" class="btn primary block">Envoyer le justificatif</button>
                        </form>
                    </details>
                @endcan
            </div>
        @empty
            <p class="note">Aucune absence ni aucun retard. Bravo !</p>
        @endforelse
    </section>
@empty
    <p>Aucun enfant n'est rattaché à ce compte. Contactez le secrétariat.</p>
@endforelse
@error('reason') <p class="error">{{ $message }}</p> @enderror
@error('comment') <p class="error">{{ $message }}</p> @enderror
@endsection
