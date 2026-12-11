@extends(auth()->user()->hasRole(\App\Enums\Role::Parent) ? 'layouts.mobile' : 'layouts.staff')
@use('App\Support\Fcfa')

@section('title', $student->full_name.' · JàngPro')

@section('content')
<div class="top">
    <div>
        <div class="date">Matricule {{ $student->matricule }}</div>
        <h1>{{ $student->full_name }}</h1>
        <div class="date">{{ $student->classroom?->name }}</div>
    </div>
</div>

@if ($sensitive)
<div class="grid-2">
    <section class="card">
        <h2>Mensualités</h2>
        <table>
            <thead><tr><th>Mois</th><th class="num">Montant</th><th class="num">Reste</th><th>Statut</th></tr></thead>
            <tbody>
            @foreach ($student->fees as $fee)
                <tr>
                    <td>{{ $fee->isTuition() ? $fee->period : $fee->label() }}</td>
                    <td class="num">{{ Fcfa::format($fee->amount) }}</td>
                    <td class="num">{{ Fcfa::format($fee->balance()) }}</td>
                    <td>
                        @if ($fee->isPaid()) <span class="badge paid">Payée</span>
                        @elseif ($fee->daysLate() > 0) <span class="badge late">Retard {{ $fee->daysLate() }} j</span>
                        @else <span class="badge wait">En attente</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
    <section class="card">
        <h2>Tuteurs</h2>
        <table>
            <tbody>
            @foreach ($student->guardians as $g)
                <tr><td class="strong">{{ $g->full_name }}</td><td>{{ $g->pivot->relationship }}</td><td>{{ $g->phone }}</td></tr>
            @endforeach
            </tbody>
        </table>
    </section>
</div>
@endif
@endsection
