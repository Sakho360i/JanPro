@extends($layout)
@use('App\Support\Fcfa')

@section('title', 'Reçu '.$receipt->number.' · JàngPro')

@section('content')
<section class="card receipt">
    <div class="receipt-head">
        <div>
            <strong>{{ config('jangpro.school.name') }}</strong><br>
            <span class="note">{{ config('jangpro.school.city') }}</span>
        </div>
        <div class="num">
            <strong>Reçu {{ $receipt->number }}</strong><br>
            <span class="note">{{ $receipt->paid_at->format('d/m/Y à H:i') }}</span>
        </div>
    </div>

    <p>Reçu de la famille de <strong>{{ $receipt->student->full_name }}</strong>
        ({{ $receipt->student->classroom?->name }}, matricule {{ $receipt->student->matricule }})
        la somme de <strong>{{ Fcfa::format($receipt->amount) }} FCFA</strong>
        par {{ $receipt->method->label() }}@if ($receipt->reference) (réf. {{ $receipt->reference }})@endif.</p>

    <table>
        <thead><tr><th>Mensualité</th><th class="num">Montant affecté (FCFA)</th></tr></thead>
        <tbody>
        @foreach ($receipt->payments as $payment)
            <tr>
                <td>{{ ucfirst(\Illuminate\Support\Carbon::createFromFormat('!Y-m', $payment->fee->period)->locale('fr')->isoFormat('MMMM YYYY')) }}</td>
                <td class="num">{{ Fcfa::format($payment->amount) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <p class="note">
        @if ($receipt->recorder) Encaissé par {{ $receipt->recorder->name }}. @endif
        @if ($receipt->sent_at) Reçu envoyé par SMS au tuteur le {{ $receipt->sent_at->format('d/m/Y à H:i') }} (simulation). @endif
        Document de démonstration, sans valeur comptable.
    </p>
</section>
<p>
    @if (auth()->user()->isStaff())
        <a class="btn" href="{{ route('admin.payments.index') }}">Retour aux paiements</a>
    @else
        <a class="btn" href="{{ route('parent.accueil') }}">Retour à l'accueil</a>
    @endif
    <span class="note">Pour l'imprimer : Ctrl + P (ou Partager puis Imprimer sur téléphone).</span>
</p>
@endsection
